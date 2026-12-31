<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Group agendas are read by the group, its service body and RSC only. */
class GroupAgendaPrivacyTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, ServiceBody> */
    private array $bodies;

    /** @var array<string, Agenda> */
    private array $agendas;

    /** @var array<string, Group> */
    private array $groups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        $day = Day::create(['ar_name' => 'x', 'en_name' => 'x']);
        $area = Neighborhood::create(['ar_name' => 'x', 'en_name' => 'x', 'city_id' => City::create(['ar_name' => 'x', 'en_name' => 'x'])->id]);
        foreach (['a', 'b'] as $name) {
            $this->bodies[$name] = ServiceBody::create([
                'ar_name' => $name, 'en_name' => $name, 'description' => 'x', 'day_id' => $day->id, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'x',
            ]);
        }
        foreach (['own' => 'a', 'same body' => 'a', 'elsewhere' => 'b'] as $name => $body) {
            $this->groups[$name] = Group::create([
                'ar_name' => $name, 'en_name' => $name, 'ar_gsr_name' => 'x', 'en_gsr_name' => 'x', 'phone' => '1', 'user_id' => User::factory()->create()->id,
                'service_body_id' => $this->bodies[$body]->id, 'neighborhood_id' => $area->id, 'ar_address' => 'x', 'en_address' => 'x',
            ]);
            $this->agendas[$name] = Agenda::create([
                'group_id' => $this->groups[$name]->id, 'agenda_date' => now(), 'service_position' => 'GSR', 'recovery_atmosphere' => 'x', 'trusted_servants' => 'x', 'financial_issues' => 'x',
                'recovery_meetings_changes' => false, 'other_topics' => [],
            ]);
        }
    }

    /** Runs the group "own" as a GSR; belongs to service body "a" otherwise. */
    private function person(?string $role): User
    {
        $user = User::factory()->create(['service_body_id' => $role === 'gsr' ? null : $this->bodies['a']->id]);
        if ($role === 'gsr') {
            $this->groups['own']->update(['user_id' => $user->id]);
        }

        return $role ? $user->assignRole(Role::findOrCreate($role, 'web')) : $user;
    }

    /** @return array<string, array{?string, list<string>, list<string>}> role, agendas, service bodies */
    public static function people(): array
    {
        return [
            'super admin' => ['super admin', ['own', 'same body', 'elsewhere'], ['a', 'b']],
            'rsc' => ['rsc', ['own', 'same body', 'elsewhere'], ['a', 'b']],
            'ServiceBody' => ['ServiceBody', ['own', 'same body'], ['a']],
            'gsr' => ['gsr', ['own'], []],
            'Committees' => ['Committees', [], []],
            'no role' => [null, [], []],
        ];
    }

    /**
     * @param  list<string>  $agendas
     * @param  list<string>  $bodies
     */
    #[DataProvider('people')]
    public function test_who_reads_which_agendas(?string $role, array $agendas, array $bodies): void
    {
        $user = $this->person($role);

        Sanctum::actingAs($user);
        $this->assertEqualsCanonicalizing(
            array_map(fn (string $name) => $this->agendas[$name]->id, $agendas),
            array_column($this->getJson('/api/v1/agendas')->assertOk()->json('data'), 'id'),
        );
        foreach ($this->agendas as $name => $agenda) {
            $this->getJson("/api/v1/agendas/$agenda->id")->assertStatus(in_array($name, $agendas, true) ? 200 : 403);
        }

        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
        foreach (['a' => 'own', 'b' => 'elsewhere'] as $name => $agenda) {
            $status = in_array($name, $bodies, true) ? 200 : 403;
            $this->get(route('serviceBody.agendas', $this->bodies[$name]))->assertStatus($status);
            $this->post(route('serviceBody.agendas.exportPdf', $this->bodies[$name]), ['agenda_ids' => [$this->agendas[$agenda]->id]])->assertStatus($status);
        }
    }

    public function test_someone_with_two_roles_reads_what_either_allows(): void
    {
        $user = $this->person('gsr')->assignRole(Role::findOrCreate('ServiceBody', 'web'));

        Sanctum::actingAs($user);
        $this->assertEqualsCanonicalizing([$this->agendas['own']->id, $this->agendas['same body']->id], array_column($this->getJson('/api/v1/agendas')->json('data'), 'id'));
    }

    /** @return array<string, array{list<string>}> areas decided by permissions */
    public static function deciders(): array
    {
        return ['by role' => [[]], 'by permission' => [['groups']]];
    }

    /** @param list<string> $areas */
    #[DataProvider('deciders')]
    public function test_the_archive_is_empty_until_a_service_body_is_assigned(array $areas): void
    {
        config(['access.by_permission' => $areas]);
        $user = $this->person('ServiceBody');
        $user->givePermissionTo(Permission::findOrCreate('view own service body groups', 'web'));
        $ids = collect($this->agendas)->pluck('id')->all();

        $this->actingAs($user)->get(route('groups-agendas.archive'))->assertOk()
            ->assertViewHas('totalAgendas', 2)
            ->assertViewHas('groups', fn ($groups) => $groups->count() === 2);

        $user->update(['service_body_id' => null]);
        $this->actingAs($user->fresh())->get(route('groups-agendas.archive'))->assertOk()
            ->assertViewHas('totalAgendas', 0)
            ->assertViewHas('archive', fn ($archive) => $archive->isEmpty())
            ->assertViewHas('groups', fn ($groups) => $groups->isEmpty());
        $this->post(route('groups-agendas.exportPdf'), ['agenda_ids' => $ids])->assertRedirect()->assertSessionHas('error');
    }

    public function test_guests_read_none(): void
    {
        $this->getJson('/api/v1/agendas')->assertUnauthorized();
        $this->getJson('/api/v1/agendas/'.$this->agendas['own']->id)->assertUnauthorized();
        $this->get(route('serviceBody.agendas', $this->bodies['a']))->assertRedirect();
    }
}
