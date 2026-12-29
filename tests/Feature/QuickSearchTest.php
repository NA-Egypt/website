<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\ServiceCommittee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QuickSearchTest extends TestCase
{
    use RefreshDatabase;

    private ServiceBody $area;

    private Neighborhood $neighborhood;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        app()->setLocale('ar');

        $day = Day::firstOrCreate(['en_name' => 'Friday'], ['ar_name' => 'الجمعة']);
        $this->area = ServiceBody::create(['en_name' => 'Area', 'ar_name' => 'منطقة', 'description' => 'Desc', 'type' => 'area', 'day_id' => $day->id,
            'date' => '2026-06-01', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'location' => 'Cairo']);
        $this->neighborhood = Neighborhood::create(['ar_name' => 'المعادي', 'en_name' => 'Maadi',
            'city_id' => City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo'])->id]);
    }

    public function test_a_super_admin_finds_every_kind_and_can_open_each_result(): void
    {
        $this->records();
        $this->actingAs($this->person('super admin'));

        $results = $this->search('نورٌ');

        $this->assertEqualsCanonicalizing(['مجموعة النور', 'لجنة النور', 'فريق النور'], array_column($results, 'title'));
        foreach ([...$results, ...$this->search('noor@example')] as $result) {
            $this->get($result['url'])->assertOk();
        }
    }

    #[DataProvider('limitedRoles')]
    public function test_other_roles_are_only_offered_what_they_can_open(string $role): void
    {
        $this->records();
        $person = $this->person($role);
        $this->group(['ar_name' => 'مجموعة النور الثانية', 'en_name' => 'Noor Two', 'user_id' => $person->id, 'service_body_id' => $this->area->id]);
        $this->actingAs($person);

        $results = [...$this->search('النور'), ...$this->search('noor')];
        foreach ($results as $result) {
            $this->assertNotSame('مستخدم', $result['kind']);
            $this->get($result['url'])->assertOk();
        }
        $this->assertSame($role === 'gsr' ? ['مجموعة النور الثانية'] : [], array_values(array_unique(array_column($results, 'title'))));
    }

    public static function limitedRoles(): array
    {
        return ['gsr' => ['gsr'], 'rsc' => ['rsc'], 'store' => ['Store Manager'], 'committee' => ['Committees']];
    }

    public function test_groups_saved_before_the_search_column_existed_are_found(): void
    {
        $person = $this->person('gsr');
        $group = $this->group(['ar_name' => 'حدائق القبة', 'en_name' => 'Hadayek', 'user_id' => $person->id, 'service_body_id' => $this->area->id]);
        Group::whereKey($group->id)->toBase()->update(['search_text' => null]);
        $this->actingAs($person);

        $this->assertSame(['حدائق القبة'], array_column($this->search('القبه'), 'title'));
    }

    public function test_a_committee_finds_its_own_workgroup(): void
    {
        $person = $this->person('Committees');
        $this->records($person);
        $this->actingAs($person);

        $this->assertEqualsCanonicalizing(['لجنة النور', 'فريق النور'], array_column($this->search('النور'), 'title'));
    }

    public function test_short_empty_and_signed_out_searches_return_nothing(): void
    {
        $this->records();
        $this->getJson(route('dashboard.search', ['q' => 'noor']))->assertUnauthorized();

        $this->actingAs($this->person('super admin'));
        foreach (['', 'n', ' ', '%%', '__'] as $query) {
            $this->assertSame([], $this->search($query), "For '{$query}'");
        }
        $this->getJson(route('dashboard.search', ['q' => str_repeat('a', 101)]))->assertUnprocessable();
    }

    public function test_the_dashboard_has_the_search_window_and_the_account_it_belongs_to(): void
    {
        $admin = $this->person('super admin');
        $page = $this->actingAs($admin)->get(route('committee-reports.index'))->assertOk();

        $page->assertSee('data-user-id="'.$admin->id.'"', false)
            ->assertSee('id="quickSearch"', false)
            ->assertSee('data-quick-search', false)
            ->assertSee('data-remember-filters="committee-reports"', false);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', __('messages.quick_search.placeholder'));
        $this->assertSame(array_keys(trans('messages.quick_search', [], 'en')), array_keys(trans('messages.quick_search', [], 'ar')));
    }

    public function test_the_browser_side_rules(): void
    {
        $result = Process::path(base_path())->run('node --test tests/js/quick-search.test.mjs');

        $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
    }

    private function records(?User $committeeUser = null): void
    {
        $owner = $committeeUser ?? User::factory()->create(['name' => 'Owner', 'email' => 'noor@example.test']);
        $this->group(['ar_name' => 'مجموعة النور', 'en_name' => 'Noor', 'user_id' => User::factory()->create(['name' => 'Someone'])->id, 'service_body_id' => $this->area->id]);
        $committee = ServiceCommittee::create(['ar_name' => 'لجنة النور', 'en_name' => 'Noor Committee', 'email' => 'c@example.test', 'user_id' => $owner->id]);
        ServiceCommittee::create(['ar_name' => 'فريق النور', 'en_name' => 'Noor Team', 'email' => 'w@example.test', 'parent_id' => $committee->id]);
    }

    /** @param  array<string, mixed>  $values */
    private function group(array $values): Group
    {
        return Group::create([...$values, 'ar_gsr_name' => 'خادم', 'en_gsr_name' => 'GSR', 'phone' => '+201000000000',
            'location' => 'Cairo', 'ar_address' => 'المعادي', 'en_address' => 'Maadi', 'group_type' => 'in_person', 'neighborhood_id' => $this->neighborhood->id]);
    }

    private function person(string $role): User
    {
        $user = User::factory()->create(['name' => 'Tester', 'email' => str_replace(' ', '', $role).'@tester.test']);
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }

    /** @return list<array{kind: string, title: string, detail: string, url: string}> */
    private function search(string $query): array
    {
        return $this->getJson(route('dashboard.search', ['q' => $query]))->assertOk()->json('data');
    }
}
