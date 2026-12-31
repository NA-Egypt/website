<?php

namespace Tests\Feature;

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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Only a super admin gives a group to another account, service body or area. */
class GroupHandoverTest extends TestCase
{
    use RefreshDatabase;

    private const OWNERSHIP = ['user_id', 'service_body_id', 'neighborhood_id'];

    private User $gsr;

    private Group $group;

    /** @var array<string, int> */
    private array $elsewhere;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        $this->gsr = $this->person('gsr');
        $this->elsewhere = $this->place(User::factory()->create());
        $this->group = Group::create($this->place($this->gsr) + $this->details('مجموعة'));
    }

    private function person(string $role): User
    {
        return User::factory()->create()->assignRole(Role::findOrCreate($role, 'web'));
    }

    /** @return array<string, int> */
    private function place(User $owner): array
    {
        $day = Day::firstOrCreate(['ar_name' => 'x', 'en_name' => 'x']);

        return [
            'user_id' => $owner->id,
            'service_body_id' => ServiceBody::create(['ar_name' => 'x', 'en_name' => 'x', 'day_id' => $day->id, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'x'])->id,
            'neighborhood_id' => Neighborhood::create(['ar_name' => 'x', 'en_name' => 'x', 'city_id' => City::create(['ar_name' => 'x', 'en_name' => 'x'])->id])->id,
        ];
    }

    /** @return array<string, string> */
    private function details(string $name): array
    {
        return ['ar_name' => $name, 'en_name' => 'abc', 'ar_gsr_name' => 'خادم', 'en_gsr_name' => 'abc', 'phone' => '1', 'ar_address' => 'abc', 'en_address' => 'abc', 'group_type' => 'Males'];
    }

    /** @param array<string, mixed> $input */
    private function save(string $where, User $user, array $input): void
    {
        if ($where === 'app') {
            Sanctum::actingAs($user);
            $this->putJson("/api/v1/groups/{$this->group->id}", $input)->assertOk();
        } else {
            $this->actingAs($user)->put(route('group.update', $this->group), $input)->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        }
    }

    /** @return array<string, array{string}> */
    public static function places(): array
    {
        return ['website' => ['website'], 'app' => ['app']];
    }

    #[DataProvider('places')]
    public function test_a_gsr_edits_their_group_but_cannot_hand_it_over(string $where): void
    {
        $before = $this->group->fresh()->only(self::OWNERSHIP);

        $this->save($where, $this->gsr, $this->elsewhere + $this->details('جديدة'));

        $this->assertSame($before, $this->group->fresh()->only(self::OWNERSHIP));
        $this->assertSame('جديدة', $this->group->fresh()->ar_name);
    }

    #[DataProvider('places')]
    public function test_a_super_admin_can_hand_it_over(string $where): void
    {
        $this->save($where, $this->person('super admin'), $this->elsewhere + $this->details('جديدة'));

        $this->assertEquals($this->elsewhere, $this->group->fresh()->only(self::OWNERSHIP));
    }

    /** What the form sends now, and what a page opened before this change still sends. */
    public function test_the_gsr_form_leaves_the_three_out_and_saves(): void
    {
        $page = $this->actingAs($this->gsr)->get(route('group.edit', $this->group))->assertOk();
        foreach (self::OWNERSHIP as $field) {
            $page->assertDontSee('name="'.$field.'"', false);
        }

        $this->save('website', $this->gsr, $this->details('جديدة'));
        $this->assertSame('جديدة', $this->group->fresh()->ar_name);

        $this->save('website', $this->gsr, $this->group->only(self::OWNERSHIP) + $this->details('قديمة'));
        $this->assertSame('قديمة', $this->group->fresh()->ar_name);
    }

    public function test_a_super_admin_must_still_choose_them_on_the_form(): void
    {
        $admin = $this->person('super admin');
        $page = $this->actingAs($admin)->get(route('group.edit', $this->group))->assertOk();
        foreach (self::OWNERSHIP as $field) {
            $page->assertSee('name="'.$field.'"', false);
        }

        $this->put(route('group.update', $this->group), $this->details('جديدة'))->assertSessionHasErrors(self::OWNERSHIP);
    }
}
