<?php

namespace Tests\Feature;

use App\Models\HelplineCall;
use App\Models\HelplineVolunteer;
use App\Models\ServiceCommittee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\LiveRoles;
use Tests\TestCase;

/**
 * What each role can do in the helpline and API analytics pages, recorded on
 * 31 December 2026 before permissions replace role names there. It describes
 * what the site does, not what it should do: a failure means someone gained or
 * lost access.
 *
 * Every request carries valid input, so "can" means the action really happened.
 */
class HelplineAnalyticsAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Two addresses the helpline pages let in by name, tested here without any role. */
    protected const PHONE = 'phone@naegypt.org';

    protected const PR = 'pr@naegypt.org';

    protected const HELPLINE = ['super admin', 'Phoneline', self::PHONE, self::PR];

    protected const ANYONE = 'anyone, signed in or not';

    protected const CAN = [
        'helpline.index' => self::HELPLINE,
        'helpline.data' => self::HELPLINE,
        'helpline.export.excel' => self::HELPLINE,
        'helpline.export.pdf' => self::HELPLINE,
        'helpline.sync.workgroup' => self::HELPLINE,
        'helpline.calls.toggle-discuss' => self::HELPLINE,
        'helpline.calls.destroy' => self::HELPLINE,
        'helpline.volunteers' => self::HELPLINE,
        'helpline.volunteers.store' => self::HELPLINE,
        'helpline.volunteers.update' => self::HELPLINE,
        'helpline.volunteers.toggle' => self::HELPLINE,
        'helpline.volunteers.destroy' => self::HELPLINE,
        // The app's list of calls does not know the two addresses.
        'api.v1.helpline-calls.index' => ['super admin', 'Phoneline'],
        // How volunteers record a call.
        'forms.helpline.show' => self::ANYONE,
        'forms.helpline.submit' => self::ANYONE,
        'api.v1.helpline-calls.store' => self::ANYONE,
        'api.v1.helpline-calls.schema' => self::ANYONE,
        'admin.api_usage.index' => ['super admin'],
        'admin.api_usage.export' => ['super admin'],
    ];

    /** What one permission opens by itself, for someone with no role. */
    protected const PERMISSION_OPENS = [
        // Did not exist on the live site. It must not open the list in the app
        // until the helpline is switched over.
        'manage helpline' => 'every helpline page',
        'Phoneline' => ['api.v1.helpline-calls.index'],
        'super admin' => ['api.v1.helpline-calls.index'],
        'view api analytics' => [],
    ];

    /** @var array<string, int> */
    protected array $people = [];

    private int $call;

    private int $volunteer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);

        foreach (LiveRoles::ROLES as $name => $permissions) {
            $user = User::factory()->create();
            if ($name !== LiveRoles::NO_ROLE) {
                foreach ($permissions as $permission) {
                    Permission::findOrCreate($permission, 'web');
                }
                $user->assignRole(Role::findOrCreate($name, 'web')->syncPermissions($permissions));
            }
            $this->people[$name] = $user->id;
        }
        foreach ([self::PHONE, self::PR] as $email) {
            $this->people[$email] = (User::firstWhere('email', $email) ?? User::factory()->create(['email' => $email]))->syncRoles([])->id;
        }

        (require database_path('migrations/2026_12_31_120000_add_helpline_permission.php'))->up();

        $this->volunteer = HelplineVolunteer::create(['name' => 'Volunteer', 'is_active' => true, 'sort_order' => 0])->id;
        $this->call = HelplineCall::create($this->newCall() + ['entry_time' => now()])->id;
        if (! ServiceCommittee::where('email', self::PHONE)->exists()) {
            ServiceCommittee::create([
                'ar_name' => 'خط المساعدة', 'en_name' => 'Helpline', 'email' => self::PHONE, 'chairman_name' => 'x', 'chairman_phone' => '1',
                'ar_address' => 'x', 'en_address' => 'x', 'location' => 'x', 'user_id' => $this->people[self::PHONE],
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function newCall(): array
    {
        return [
            'duration' => 'less_than_5', 'call_date' => now()->toDateString(), 'call_time_shift' => '10:00 AM - 12:00 PM', 'caller_type' => 'عضو حالي',
            'referral_source' => 'صديق', 'volunteer_name' => 'Someone', 'is_step_12' => 0, 'call_brief' => 'x', 'discuss_in_meeting' => 0,
        ];
    }

    /** "yes", "no" (refused), or "sign in". Anything else fails the test. */
    protected function attempt(?User $user, string $name): string
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, $name);
        $record = str_contains($name, 'volunteers') ? $this->volunteer : $this->call;
        $input = match ($name) {
            'helpline.volunteers.store', 'helpline.volunteers.update' => ['name' => 'New name'],
            'forms.helpline.submit', 'api.v1.helpline-calls.store' => $this->newCall(),
            default => [],
        };
        $method = $route->methods()[0];
        $isApi = str_starts_with($name, 'api.');

        DB::beginTransaction();
        $this->app['session.store']->flush();
        $this->app['auth']->forgetGuards();
        if ($user) {
            $isApi ? Sanctum::actingAs($user->fresh()) : $this->actingAs($user->fresh());
        }
        $response = $this->from('/came-from')->call($method, route($name, $route->parameterNames() ? [$record] : []), $input, server: $isApi ? ['HTTP_ACCEPT' => 'application/json'] : []);
        $session = $this->app['session.store'];
        $result = match (true) {
            $response->getStatusCode() === 403 => 'no',
            $response->getStatusCode() === 401, $user === null && $response->isRedirect(url('/')) => 'sign in',
            $response->isSuccessful(), $response->isRedirect() && $method !== 'GET' && $session->hasAny(['success', 'success_submitted']) => 'yes',
            default => 'unexpected: '.$response->getStatusCode().' '.$response->headers->get('Location').' '.json_encode($session->all(), JSON_UNESCAPED_UNICODE).$response->exception?->getMessage(),
        };
        DB::rollBack();

        return $result;
    }

    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return array_combine(array_keys(static::CAN), array_map(fn (string $action) => [$action], array_keys(static::CAN)));
    }

    #[DataProvider('actions')]
    public function test_who_can(string $action): void
    {
        $can = static::CAN[$action];
        $expected = ['guest' => $can === self::ANYONE ? 'yes' : 'sign in'];
        $actual = ['guest' => $this->attempt(null, $action)];
        foreach ($this->people as $person => $id) {
            $expected[$person] = $can === self::ANYONE || in_array($person, $can, true) ? 'yes' : 'no';
            $actual[$person] = $this->attempt(User::findOrFail($id), $action);
        }

        $this->assertSame($expected, $actual);

        // The one planned gain: the two addresses would also get the list in the app.
        $planned = $action === 'api.v1.helpline-calls.index' ? [
            ['user_id' => $this->people[self::PHONE], 'rule' => 'list helpline calls in the app', 'permission_says' => 'yes'],
            ['user_id' => $this->people[self::PR], 'rule' => 'list helpline calls in the app', 'permission_says' => 'yes'],
        ] : [];
        $this->assertSame($planned, array_map(fn ($record) => $record->context, Log::channel('access')->getLogger()->getHandlers()[0]->getRecords()));
    }

    public function test_what_one_permission_opens(): void
    {
        foreach (static::PERMISSION_OPENS as $permission => $opens) {
            $user = User::factory()->create();
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
            $expected = $actual = [];
            foreach (static::CAN as $action => $can) {
                $isOpened = is_array($opens) ? in_array($action, $opens, true) : (str_starts_with($action, 'helpline.') || ($opens === 'every helpline page and the list in the app' && str_contains($action, 'helpline')));
                $expected[$action] = $isOpened || $can === self::ANYONE ? 'yes' : 'no';
                $actual[$action] = $this->attempt($user, $action);
            }

            $this->assertSame($expected, $actual, $permission);
        }
    }

    public function test_every_page_in_this_area_is_covered(): void
    {
        $pages = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (preg_match('/\\\\(Helpline|ApiUsage)\w*Controller@/', $route->getActionName())) {
                $pages[] = $route->getName();
            }
        }

        $this->assertEqualsCanonicalizing(array_values(array_unique($pages)), array_keys(static::CAN));
    }

    public function test_the_menu_links_each_person_sees(): void
    {
        $helpline = ['helpline.index', 'helpline.volunteers', 'forms.helpline.show'];
        $expected = ['super admin' => [...$helpline, 'admin.api_usage.index'], 'Phoneline' => $helpline, self::PHONE => $helpline, self::PR => $helpline];
        foreach ($this->people as $person => $id) {
            $this->app['auth']->forgetGuards();
            $this->actingAs(User::findOrFail($id));
            $menu = Blade::render('<x-side-bar/>');
            $seen = array_filter([...$helpline, 'admin.api_usage.index'], fn (string $page) => str_contains($menu, 'href="'.route($page).'"'));

            $this->assertSame($expected[$person] ?? [], array_values($seen), $person);
        }
    }

    /**
     * Any account given one of the addresses gets in, whoever it belongs to.
     */
    public function test_known_oddity_the_two_addresses_open_the_helpline_by_themselves(): void
    {
        $person = User::findOrFail($this->people[self::PR]);
        $this->assertSame('yes', $this->attempt($person, 'helpline.index'));

        // Now also through the permission the account was given.
        $person->update(['email' => 'someone.else@example.test']);
        $this->assertSame('yes', $this->attempt($person, 'helpline.index'));
        $person->syncPermissions([]);
        $this->assertSame('no', $this->attempt($person, 'helpline.index'));

        $other = User::findOrFail($this->people[LiveRoles::NO_ROLE]);
        $other->update(['email' => self::PR]);
        $this->assertSame('yes', $this->attempt($other, 'helpline.index'));
    }
}
