<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\User;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UsersListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        foreach (RoleCatalog::PROTECTED as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->actingAs($this->person('Admin', ['last_login_at' => now()], 'super admin'));
    }

    private function person(string $name, array $values = [], string ...$roles): User
    {
        $user = User::factory()->create(['display_name' => $name, 'last_login_at' => null]);
        $user->forceFill($values)->save();
        $user->assignRole($roles);

        return $user;
    }

    /** @return array<int, string> */
    private function names(array $filters): array
    {
        return collect($this->getJson(route('users.index', $filters + ['per_page' => 100]))->assertOk()->json('data'))
            ->pluck('formatted_name')->sort()->values()->all();
    }

    private function body(string $name): ServiceBody
    {
        $day = Day::first() ?? Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday']);

        return ServiceBody::create([
            'en_name' => $name, 'ar_name' => $name, 'description' => 'D', 'type' => 'rsc', 'day_id' => $day->id,
            'date' => '2026-06-01', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'location' => 'L',
        ]);
    }

    public function test_each_card_shows_the_number_its_filter_lists(): void
    {
        $this->person('Recent', ['last_login_at' => now()->subDay()], 'gsr');
        $this->person('Long ago', ['last_login_at' => now()->subYear()], 'gsr');
        $this->person('Never', [], 'gsr');
        $this->person('Stopped', ['last_login_at' => now(), 'deactivated_at' => now()], 'gsr');
        $this->person('Stopped, never came', ['deactivated_at' => now()]);

        $counts = $this->getJson(route('users.index'))->assertOk()->json('counts');
        foreach (['all' => [], 'recent' => ['status' => 'recent'], 'never' => ['status' => 'never'], 'deactivated' => ['status' => 'deactivated'], 'no_role' => ['no_role' => 1]] as $card => $filter) {
            $this->assertSame($counts[$card], $this->getJson(route('users.index', $filter))->json('total'), $card);
        }

        $this->assertSame(['Stopped', 'Stopped, never came'], $this->names(['status' => 'deactivated']));
        $this->assertContains('Never', $this->names(['status' => 'never']));
        $this->assertNotContains('Stopped, never came', $this->names(['status' => 'never']));
        $this->assertContains('Long ago', $this->names(['status' => 'active']));
        $this->assertNotContains('Long ago', $this->names(['status' => 'recent']));
        $this->assertContains('Stopped, never came', $this->names(['no_role' => 1]));

        // Everyone has exactly one of the three states.
        $total = array_sum(array_map(fn ($status) => $this->getJson(route('users.index', ['status' => $status]))->json('total'), ['active', 'never', 'deactivated']));
        $this->assertSame(User::count(), $total);
    }

    public function test_service_body_filter_matches_the_service_body_shown(): void
    {
        [$north, $south] = [$this->body('North'), $this->body('South')];
        $this->person('Servant', ['service_body_id' => $north->id], 'ServiceBody');
        // Their own account says North, but a GSR belongs where their group is.
        $gsr = $this->person('Gsr', ['service_body_id' => $north->id], 'gsr');
        $city = City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo']);
        $area = Neighborhood::create(['ar_name' => 'حي', 'en_name' => 'Area', 'city_id' => $city->id]);
        Group::create([
            'ar_name' => 'مجموعة', 'en_name' => 'Group', 'ar_gsr_name' => 'م', 'en_gsr_name' => 'G', 'user_id' => $gsr->id,
            'phone' => '0100', 'location' => 'L', 'ar_address' => 'ع', 'en_address' => 'A', 'group_type' => 'open',
            'service_body_id' => $south->id, 'neighborhood_id' => $area->id, 'capacity' => 10,
        ]);

        $this->assertSame(['Servant'], $this->names(['service_body_id' => $north->id]));
        $this->assertSame(['Gsr'], $this->names(['service_body_id' => $south->id]));
        $row = collect($this->getJson(route('users.index', ['service_body_id' => $south->id]))->json('data'))->first();
        $this->assertSame('South', $row['service_body_name']);
    }

    public function test_search_finds_readable_names_and_roles_and_combines_with_filters(): void
    {
        app()->setLocale('ar');
        $gsr = $this->person('منى', ['name' => 'mona.x'], 'gsr');
        $this->person('منى أخرى', ['last_login_at' => now()], 'Workgroups');

        $this->assertSame(['منى', 'منى أخرى'], $this->names(['search' => 'منى']));
        $this->assertSame(['منى'], $this->names(['search' => 'منى', 'status' => 'never']));
        $this->assertSame(['منى'], $this->names(['search' => 'mona.x']));
        $this->assertContains('منى', $this->names(['search' => 'ممثل المجموعة']));
        $this->assertNotContains('منى أخرى', $this->names(['search' => 'ممثل المجموعة']));

        $row = collect($this->getJson(route('users.index', ['search' => $gsr->email]))->json('data'))->first();
        $this->assertSame([RoleCatalog::label('gsr')], $row['role_labels']);
        $this->assertSame('never', $row['status']);
    }

    public function test_page_has_translated_filters_and_one_wording_for_signing_in_as_someone(): void
    {
        $this->assertSame(array_keys(trans('users_list', [], 'en')), array_keys(trans('users_list', [], 'ar')));
        foreach (['en' => 'Sign in as this user', 'ar' => 'الدخول كهذا المستخدم'] as $locale => $wording) {
            app()->setLocale($locale);
            $this->assertSame($wording, __('messages.impersonate_user'));
            $page = $this->get(route('users.index'))->assertOk();
            $this->assertSame(RoleCatalog::label('gsr'), collect($page->viewData('roles'))->firstWhere('name', 'gsr')['label']);
            $page->assertDontSee('users_list.');
        }
    }

    public function test_the_list_does_not_send_secrets(): void
    {
        $row = $this->getJson(route('users.index'))->json('data.0');
        foreach (['password', 'remember_token'] as $field) {
            $this->assertArrayNotHasKey($field, $row);
        }
    }
}
