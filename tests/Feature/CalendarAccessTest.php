<?php

namespace Tests\Feature;

use App\Livewire\YearlyCalendar;
use App\Models\CalendarEvent;
use App\Models\Day;
use App\Models\Event;
use App\Models\ServiceBody;
use App\Models\ServiceCommittee;
use App\Models\User;
use App\Services\AccessRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\LiveRoles;
use Tests\TestCase;

use function Livewire\invade;

/**
 * What each role can do in the calendar, recorded on 31 December 2026 before
 * permissions replace role names there. It describes what the site does, not
 * what it should do: a failure means someone gained or lost access.
 *
 * Every request carries valid input, so "can" means the action really happened.
 */
class CalendarAccessTest extends TestCase
{
    use RefreshDatabase;

    protected const ANYONE = 'anyone, signed in or not';

    protected const SIGNED_IN = 'anyone signed in';

    /** Write events, and change or delete their own. */
    protected const WRITERS = ['super admin', 'Committees', 'ServiceBody', 'rsc', 'Lit User'];

    /** Change or delete anyone's events, and choose the main event of the home page. */
    protected const MANAGERS = ['super admin', 'rsc'];

    /** "own" and "other" say who wrote the event; "hero" is the main event of the home page. */
    protected const CAN = [
        'frontend.events' => self::ANYONE,
        'frontend.events.feed' => self::ANYONE,
        'frontend.events.show' => self::ANYONE,
        'frontend.events.ics' => self::ANYONE,
        'web-calendar-events.index' => self::ANYONE,
        'api.v1.calendar-events.index' => self::ANYONE,
        'api.v1.calendar-events.show' => self::ANYONE,
        'api.v1.events.index' => self::ANYONE,
        'api.v1.events.show' => self::ANYONE,

        'calendar.index' => self::SIGNED_IN,
        'web-calendar-events.preview' => self::SIGNED_IN,

        'web-calendar-events.store' => self::WRITERS,
        'web-calendar-events.store | hero' => self::MANAGERS,
        'web-calendar-events.update | own' => self::WRITERS,
        'web-calendar-events.update | other' => self::MANAGERS,
        'web-calendar-events.update | own hero' => self::MANAGERS,
        'web-calendar-events.destroy | own' => self::WRITERS,
        'web-calendar-events.destroy | other' => self::MANAGERS,
        'web-calendar-events.restore | own' => self::WRITERS,
        'web-calendar-events.restore | other' => self::MANAGERS,

        'api.v1.calendar-events.store' => self::WRITERS,
        'api.v1.calendar-events.store | hero' => self::MANAGERS,
        'api.v1.calendar-events.update | own' => self::WRITERS,
        'api.v1.calendar-events.update | other' => self::MANAGERS,
        'api.v1.calendar-events.update | own hero' => self::MANAGERS,
        'api.v1.calendar-events.destroy | own' => self::WRITERS,
        'api.v1.calendar-events.destroy | other' => self::MANAGERS,

        // The older list of events knows no owner: any writer changes any event.
        'api.v1.events.store' => self::WRITERS,
        'api.v1.events.update' => self::WRITERS,
        'api.v1.events.destroy' => self::WRITERS,

        // Actions of the yearly calendar page.
        'page.selectDateRange' => self::WRITERS,
        'page.saveEvent' => self::WRITERS,
        'page.saveEvent | hero' => self::MANAGERS,
        'page.editEvent | own' => self::WRITERS,
        'page.editEvent | other' => self::MANAGERS,
        'page.saveEvent | own' => self::WRITERS,
        'page.saveEvent | other' => self::MANAGERS,
        'page.saveEvent | own hero' => self::MANAGERS,
        'page.deleteEvent | own' => self::WRITERS,
        'page.deleteEvent | other' => self::MANAGERS,
    ];

    /** What one permission opens by itself, for someone with no role. */
    protected const PERMISSION_OPENS = [
        'create calendar events' => [
            'web-calendar-events.store', 'web-calendar-events.update | own', 'web-calendar-events.destroy | own', 'web-calendar-events.restore | own',
            'api.v1.calendar-events.store', 'api.v1.calendar-events.update | own', 'api.v1.calendar-events.destroy | own',
            'api.v1.events.store', 'api.v1.events.update', 'api.v1.events.destroy',
            'page.selectDateRange', 'page.saveEvent', 'page.editEvent | own', 'page.saveEvent | own', 'page.deleteEvent | own',
        ],
        // Changes existing events, but cannot write one or use the yearly page's own actions.
        'manage calendar events' => [
            'web-calendar-events.update | own', 'web-calendar-events.update | other', 'web-calendar-events.update | own hero',
            'web-calendar-events.destroy | own', 'web-calendar-events.destroy | other', 'web-calendar-events.restore | own', 'web-calendar-events.restore | other',
            'api.v1.calendar-events.update | own', 'api.v1.calendar-events.update | other', 'api.v1.calendar-events.update | own hero',
            'api.v1.calendar-events.destroy | own', 'api.v1.calendar-events.destroy | other',
        ],
        // Only the yearly page's own actions know it.
        'can_manage_calendar' => ['page.selectDateRange', 'page.saveEvent', 'page.editEvent | own', 'page.saveEvent | own', 'page.deleteEvent | own'],
    ];

    private const TITLE = 'Changed by the test';

    /** @var array<string, int> */
    protected array $people = [];

    private int $stranger;

    private int $olderEvent;

    /** @var array<string, int> */
    private array $links = [];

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
        (require database_path('migrations/2026_12_31_120000_add_helpline_permission.php'))->up(); // The side menu asks about it.
        $this->stranger = User::factory()->create()->id;

        $day = new Day;
        $day->name = 'Saturday';
        $day->save();
        $body = ServiceBody::create([
            'ar_name' => 'منطقة', 'en_name' => 'Body', 'day_id' => $day->id, 'description' => 'x', 'type' => 'rsc',
            'date' => '2026-06-01', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'location' => 'Cairo',
        ]);
        ServiceCommittee::create([
            'ar_name' => 'منظم', 'en_name' => 'Organizer', 'chairman_name' => 'x', 'chairman_phone' => '1', 'ar_address' => 'x', 'en_address' => 'x',
            'location' => 'x', 'status' => 'active', 'user_id' => $this->stranger,
        ]);
        $this->links = ['service_body_id' => $body->id, 'day_id' => $day->id];
        $this->olderEvent = Event::create(['name' => 'Older', 'description' => 'x', 'date' => '2027-02-01'] + $this->links)->id;
    }

    /** @return array<string, mixed> */
    private function fields(bool $hero): array
    {
        return [
            'title' => self::TITLE, 'start' => now()->addDays(5)->format('Y-m-d\TH:i'), 'end' => now()->addDays(5)->addHour()->format('Y-m-d\TH:i'),
            'description' => 'x', 'color' => '#00698f', 'organizer' => 'Organizer', 'location' => 'Cairo', 'recurrence' => ['once'],
        ] + ($hero ? ['is_hero' => true] : []);
    }

    /** "yes", "no" (refused, or the choice of main event ignored), or "sign in". Anything else fails the test. */
    protected function attempt(?User $user, string $action): string
    {
        [$name, $case] = array_pad(explode(' | ', $action), 2, '');
        $hero = str_contains($case, 'hero');
        DB::beginTransaction();
        $event = CalendarEvent::create(['title' => 'Before', 'user_id' => $user && ! str_contains($case, 'other') ? $user->id : $this->stranger, 'is_hero' => false] + $this->fields(false));
        if ($name === 'web-calendar-events.restore') {
            $event->delete();
        }
        $this->app['session.store']->flush();
        $this->app['auth']->forgetGuards();
        $status = str_starts_with($name, 'page.')
            ? $this->usePage($user, substr($name, 5), $case === '' || $case === 'hero' ? null : $event->id, $hero)
            : $this->request($user, $name, $event, $hero);

        $result = match (true) {
            $status === 403 => 'no',
            $status === 401 => 'sign in',
            $status >= 200 && $status < 300 => $this->happened($name, $case, $event->id, $hero),
            default => "unexpected: $status",
        };
        DB::rollBack();

        return $result;
    }

    private function request(?User $user, string $name, CalendarEvent $event, bool $hero): int
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, $name);
        $isApi = str_starts_with($name, 'api.');
        $isOlder = str_starts_with($name, 'api.v1.events.');
        $record = $isOlder ? $this->olderEvent : $event->id;
        $parameters = match ($name) {
            'frontend.events.show', 'frontend.events.ics' => [$record, $event->start->toDateString()],
            default => $route->parameterNames() ? [$record] : [],
        };
        $input = match (true) {
            str_ends_with($name, 'store'), str_ends_with($name, 'update') => $isOlder
                ? ['name' => self::TITLE, 'description' => 'x', 'date' => '2027-02-01'] + $this->links
                : $this->fields($hero),
            str_ends_with($name, 'preview') => ['recurrence' => ['weekly']] + $this->fields(false),
            default => [],
        };
        if ($user) {
            $isApi ? Sanctum::actingAs($user->fresh()) : $this->actingAs($user->fresh());
        }
        $response = $this->call($route->methods()[0], route($name, $parameters), $input, server: $name === 'calendar.index' ? [] : ['HTTP_ACCEPT' => 'application/json']);

        return $user === null && $response->isRedirect(url('/')) ? 401 : $response->getStatusCode();
    }

    /** Actions of the yearly calendar page, sent the way its buttons would. */
    private function usePage(?User $user, string $method, ?int $eventId, bool $hero): int
    {
        if ($user) {
            $this->actingAs($user->fresh());
        }
        $page = Livewire::test(YearlyCalendar::class);
        if ($method === 'saveEvent') {
            $page->set($this->fields($hero) + ['eventId' => $eventId]);
        } elseif ($method === 'deleteEvent') {
            $page->set('eventId', $eventId);
        }
        $page->call($method, ...match ($method) {
            'editEvent' => [$eventId],
            'selectDateRange' => ['2027-01-05', '2027-01-06'],
            default => [],
        });

        $status = invade($page)->lastState->getResponse()->getStatusCode();
        if ($status === 200) {
            $page->assertHasNoErrors();
        }

        return $status;
    }

    private function happened(string $name, string $case, int $eventId, bool $hero): string
    {
        $event = CalendarEvent::withTrashed()->findOrFail($eventId);
        $older = str_starts_with($name, 'api.v1.events.');
        $method = substr($name, (int) strrpos($name, '.') + 1);
        $isNew = $method === 'store' || ($method === 'saveEvent' && in_array($case, ['', 'hero'], true));

        $done = match (true) {
            $older && in_array($method, ['store', 'update'], true) => Event::where('name', self::TITLE)->exists(),
            $older && $method === 'destroy' => ! Event::whereKey($this->olderEvent)->exists(),
            $isNew => CalendarEvent::where('title', self::TITLE)->whereKeyNot($eventId)->where('is_hero', $hero)->exists(),
            $method === 'update', $method === 'saveEvent' => $event->title === self::TITLE && $event->is_hero === $hero,
            $method === 'destroy', $method === 'deleteEvent' => $event->trashed(),
            $method === 'restore' => ! $event->trashed(),
            default => true,
        };

        // Without the right to it, the choice of main event is dropped and the rest is saved.
        return $done ? 'yes' : ($hero ? 'no' : 'nothing happened');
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
        $expected = ['guest' => match (true) {
            $can === self::ANYONE => 'yes',
            str_starts_with($action, 'page.') => 'no',
            default => 'sign in',
        }];
        $actual = ['guest' => $this->attempt(null, $action)];
        foreach ($this->people as $person => $id) {
            $expected[$person] = is_string($can) || in_array($person, $can, true) ? 'yes' : 'no';
            $actual[$person] = $this->attempt(User::findOrFail($id), $action);
        }

        $this->assertSame($expected, $actual);
        $this->assertSame([], $this->differences(), 'A permission would answer differently.');
    }

    /** @return list<array<mixed>> what the silent comparison wrote down */
    protected function differences(): array
    {
        return array_map(fn ($record) => $record->context, Log::channel('access')->getLogger()->getHandlers()[0]->getRecords());
    }

    /** @return array<string, array{string}> */
    public static function permissions(): array
    {
        return array_combine(array_keys(static::PERMISSION_OPENS), array_map(fn (string $name) => [$name], array_keys(static::PERMISSION_OPENS)));
    }

    #[DataProvider('permissions')]
    public function test_what_one_permission_opens(string $permission): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        $expected = $actual = [];
        foreach (static::CAN as $action => $can) {
            $expected[$action] = is_string($can) || in_array($action, static::PERMISSION_OPENS[$permission], true) ? 'yes' : 'no';
            $actual[$action] = $this->attempt($user, $action);
        }

        $this->assertSame($expected, $actual);
    }

    public function test_every_page_in_this_area_is_covered(): void
    {
        $pages = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (preg_match('/(\\\\(Calendar|Frontend)?EventController@|YearlyCalendar)/', $route->getActionName())) {
                $pages[] = $route->getName();
            }
        }
        $covered = array_filter(array_map(fn (string $action) => explode(' | ', $action)[0], array_keys(static::CAN)), fn (string $name) => ! str_starts_with($name, 'page.'));

        $this->assertEqualsCanonicalizing(array_values(array_unique($pages)), array_values(array_unique($covered)));
    }

    protected function writerWhoManagesWithoutTheRscRole(): User
    {
        $user = User::factory()->create();

        return $user->givePermissionTo(Permission::findOrCreate('create calendar events', 'web'), Permission::findOrCreate('manage calendar events', 'web'));
    }

    /** One such account exists on the live site. The website already lets it do this. */
    public function test_managing_events_by_permission_does_not_count_in_the_yearly_pages_own_actions(): void
    {
        $user = $this->writerWhoManagesWithoutTheRscRole();

        $this->assertSame('yes', $this->attempt($user, 'web-calendar-events.update | other'));
        $this->assertSame([], $this->differences());
        $this->assertSame('no', $this->attempt($user, 'page.saveEvent | other'));
        $this->assertSame([['user_id' => $user->id, 'rule' => 'manage all events on the yearly page', 'permission_says' => 'yes']], $this->differences());
    }

    /** Until the switch, the role is enough even if someone takes its permissions away. */
    public function test_the_rsc_role_is_enough_without_its_permissions(): void
    {
        Role::findByName('rsc')->revokePermissionTo(['create calendar events', 'manage calendar events']);
        $rsc = User::findOrFail($this->people['rsc']);

        $isSwitched = AccessRules::usesPermissions('calendar');
        foreach (['web-calendar-events.store', 'web-calendar-events.destroy | other', 'api.v1.events.update', 'page.saveEvent', 'page.saveEvent | other'] as $action) {
            $this->assertSame($isSwitched ? 'no' : 'yes', $this->attempt($rsc, $action), $action);
        }
    }

    /** The buttons on the public events page and the yearly calendar, and the menu link. */
    public function test_the_buttons_and_menu_link_each_role_sees(): void
    {
        foreach ($this->people as $person => $id) {
            $this->app['auth']->forgetGuards();
            $this->actingAs(User::findOrFail($id));
            foreach (['frontend.events', 'calendar.index'] as $page) {
                $html = $this->get(route($page))->assertOk()->getContent();
                $this->assertSame(in_array($person, self::WRITERS, true), (bool) preg_match('/\sdata-can-create[\s>]/', $html), "$person writes on $page");
                $this->assertSame(in_array($person, self::MANAGERS, true), (bool) preg_match('/\sdata-can-manage[\s>]/', $html), "$person manages on $page");
            }
            // Store Managers can open the page, but have no link to it.
            $this->assertSame($person !== 'Store Manager', str_contains(Blade::render('<x-side-bar/>'), 'href="'.route('calendar.index').'"'), $person);
        }
    }
}
