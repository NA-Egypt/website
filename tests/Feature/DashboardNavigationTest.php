<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\ServiceCommittee;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The dashboard only offers links the person can open. */
class DashboardNavigationTest extends TestCase
{
    use RefreshDatabase;

    /** The permissions each role has on the live site. */
    private const PERMISSIONS = [
        'super admin' => ['manage store', 'manage whatsapp', 'view whatsapp chats', 'view lit inventory', 'view lit ledger', 'view inventory slips'],
        'rsc' => ['approve sb agenda', 'create sb agenda', 'edit sb agenda', 'delete sb agenda', 'manage own forms', 'view inventory slips', 'view lit ledger'],
        'ServiceBody' => ['edit literature requests', 'manage literature requests', 'manage own forms'],
        'gsr' => [],
        'Committees' => ['manage own forms'],
        'Workgroups' => [],
        'Phoneline' => ['reply whatsapp messages', 'view whatsapp chats'],
        'Form Builder' => ['manage own forms'],
        'Store Manager' => ['edit literature requests', 'manage literature requests', 'manage store', 'view inventory slips', 'view lit ledger'],
        'Lit User' => ['acknowledge inventory slips', 'edit literature requests', 'manage literature requests', 'view inventory slips', 'view lit inventory', 'view lit ledger'],
        'Treasurer' => ['approve literature requests', 'edit literature requests', 'manage literature requests'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('storagebox');
        Http::fake();
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
    }

    /** @return array<string, array{list<string>}> */
    public static function people(): array
    {
        $combinations = [
            ...array_map(fn (string $role) => [$role], array_keys(self::PERMISSIONS)),
            ['gsr', 'super admin'], ['Committees', 'Lit User'], ['Committees', 'Workgroups'], ['Phoneline', 'Workgroups'], [],
        ];

        return array_combine(
            array_map(fn (array $roles) => implode(' + ', $roles) ?: 'no role', $combinations),
            array_map(fn (array $roles) => [$roles], $combinations),
        );
    }

    /** @param list<string> $roles */
    #[DataProvider('people')]
    public function test_every_menu_and_home_link_opens(array $roles): void
    {
        $user = $this->person($roles);

        $links = $this->links($this->as($user)->get(route('calendar.index'))->assertOk(), '#menu a[href]');
        $this->assertNotEmpty($links);
        $home = $this->as($user)->get(route('dashboard'));
        if ($home->isOk()) {
            $links = [...$links, ...$this->links($home, 'main a[href]')];
        }

        foreach (array_unique($links) as $link) {
            $status = $this->as($user)->get($link)->status();
            $this->assertContains($status, [200, 302], "$link answers $status");
        }
    }

    public function test_the_reports_link_is_still_offered_to_everyone_who_can_open_it(): void
    {
        foreach (['super admin', 'rsc', 'ServiceBody', 'gsr', 'Committees', 'Workgroups'] as $role) {
            $page = $this->as($this->person([$role]))->get(route('calendar.index'));

            $this->assertContains(route('committee-reports.index'), $this->links($page, '#menu a[href]'), $role);
        }
    }

    public function test_home_numbers_stay_visible_without_a_link(): void
    {
        $home = $this->as($this->person(['ServiceBody']))->get(route('dashboard'))->assertOk();

        $home->assertSeeInOrder(['class="home-totals"', '<strong>0</strong><span>'.__('messages.Meetings').'</span>'], false);
        $this->assertNotContains(route('meeting.index'), $this->links($home, 'main a[href]'));
    }

    public function test_a_committee_returns_to_its_own_page_after_saving_its_details(): void
    {
        $user = $this->person(['Committees']);
        $committee = ServiceCommittee::firstWhere('user_id', $user->id);

        $page = $this->as($user)->followingRedirects()->put(route('serviceCommittee.update', $committee), [
            'ar_name' => 'اسم جديد', 'en_name' => 'New name', 'email' => $user->email,
        ])->assertOk();

        $this->assertSame('New name', $committee->fresh()->en_name);
        $page->assertSee(__('messages.service_committee_updated_success'));
    }

    public function test_the_right_menu_link_is_highlighted(): void
    {
        $result = Process::path(base_path())->run(['node', '--test', 'tests/js/sidebar.test.mjs']);

        $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
    }

    /** Signs in with a fresh copy, so no roles or relations are remembered between requests. */
    private function as(User $user): static
    {
        return $this->actingAs($user->fresh());
    }

    /** @return list<string> */
    private function links(TestResponse $response, string $selector): array
    {
        $links = [];
        foreach (HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelectorAll($selector) as $link) {
            if (str_starts_with($link->getAttribute('href'), url('/'))) {
                $links[] = $link->getAttribute('href');
            }
        }

        return $links;
    }

    /** @param list<string> $roles */
    private function person(array $roles): User
    {
        $user = User::factory()->create();
        foreach ($roles as $name) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            foreach (self::PERMISSIONS[$name] as $permission) {
                $role->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
            }
            $user->assignRole($role);
        }

        if (array_intersect($roles, ['Committees', 'Workgroups', 'rsc'])) {
            ServiceCommittee::create([
                'ar_name' => 'لجنة '.$user->id, 'en_name' => 'Committee '.$user->id,
                'user_id' => $user->id, 'email' => $user->email,
            ]);
        }
        if (array_intersect($roles, ['ServiceBody', 'gsr'])) {
            $day = Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday']);
            $area = ServiceBody::create([
                'ar_name' => 'منطقة', 'en_name' => 'Area', 'day_id' => $day->id,
                'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'Cairo',
            ]);
            $user->forceFill(['service_body_id' => $area->id])->save();
        }
        if (in_array('gsr', $roles, true)) {
            $city = City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo']);
            Group::create([
                'ar_name' => 'مجموعة الأمل', 'en_name' => 'Hope Group', 'ar_gsr_name' => 'أ', 'en_gsr_name' => 'A',
                'phone' => '+201000000000', 'location' => 'Cairo', 'ar_address' => 'المعادي', 'en_address' => 'Maadi',
                'service_body_id' => $area->id, 'user_id' => $user->id, 'group_type' => 'in_person',
                'neighborhood_id' => Neighborhood::create(['ar_name' => 'المعادي', 'en_name' => 'Maadi', 'city_id' => $city->id])->id,
            ]);
        }

        return $user;
    }
}
