<?php

namespace Tests\Support;

use App\Models\Agenda;
use App\Models\ChangeRequest;
use App\Models\City;
use App\Models\Day;
use App\Models\DirectOnlineGroup;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\Option;
use App\Models\ScMeeting;
use App\Models\ServiceBody;
use App\Models\ServiceBodyAgenda;
use App\Models\ServiceBodyAgendaAttachment;
use App\Models\ServiceCommittee;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Tries the group, meeting and agenda pages as each role.
 *
 * Access there also depends on the group or service body a person has, so a
 * case is "page | position | whose record, its state":
 * - position: "nothing", "group" (runs one) or "service body" (assigned to one)
 * - whose: "own" (their group, or what belongs to their service body), "body"
 *   (another group in their service body), "online" or "other"
 *
 * Every request carries valid input, so "can" means the action really happened.
 */
abstract class GroupAccessTestCase extends TestCase
{
    use RefreshDatabase;

    protected const GUEST = 'guest';

    /** Four people with the ServiceBody role also hold agenda permissions themselves. */
    protected const AGENDA_WRITER = 'ServiceBody, writes agendas';

    protected const ANYONE = 'anyone, signed in or not';

    protected const SIGNED_IN = 'anyone signed in';

    protected const NOBODY = [];

    protected const SUPER_ADMIN = ['super admin'];

    protected const RSC = ['super admin', 'rsc'];

    protected const GSR = ['super admin', 'gsr'];

    protected const GSR_OR_RSC = ['super admin', 'gsr', 'rsc'];

    protected const SERVICE_BODY = ['super admin', 'ServiceBody', self::AGENDA_WRITER];

    protected const SERVICE_BODY_OR_RSC = ['super admin', 'ServiceBody', 'rsc', self::AGENDA_WRITER];

    /** @var array<string, array<string, string|list<string>>> page => case => who can */
    protected const CAN = [];

    /** The actions that must all be in CAN. */
    protected const CONTROLLERS = '';

    private const MARK = 'TESTED';

    /** @var array<string, int> */
    protected array $people = [];

    private int $stranger;

    /** @var array{own: ServiceBody, other: ServiceBody} */
    private array $bodies;

    /** @var array{own: Group, body: Group, other: Group} */
    private array $groups;

    private DirectOnlineGroup $online;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class, ThrottleRequests::class]);
        Model::preventLazyLoading(false); // As on the live site.
        Storage::fake('local');
        Storage::fake('storagebox');
        Queue::fake();
        Notification::fake();
        Mail::fake();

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
        $writer = User::factory()->create()->assignRole('ServiceBody')->givePermissionTo('create sb agenda', 'edit sb agenda', 'delete sb agenda');
        $this->people[self::AGENDA_WRITER] = $writer->id;
        $this->stranger = User::factory()->create()->id;
        LiveRoles::addNewPermissions();

        $this->records();

        // Without this list the archive page would start a real background command.
        Cache::put('storagebox_agendas_files_list', array_map(
            fn (string $body) => ['name' => "old_$body.pdf", 'path' => "Archives/x/$body/old_$body.pdf", 'size' => 1], ['Own', 'Else']
        ));
    }

    private function records(): void
    {
        $day = Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday', 'name' => 'Saturday']);
        Topic::forceCreate(['id' => 6, 'ar_name' => 'x', 'en_name' => 'x']); // Meetings without a topic get this one.
        Option::create(['ar_name' => 'x', 'en_name' => 'x']);
        $city = City::create(['ar_name' => 'x', 'en_name' => 'x']);
        $area = Neighborhood::create(['ar_name' => 'x', 'en_name' => 'x', 'city_id' => $city->id]);
        $committee = ServiceCommittee::create([
            'ar_name' => 'x', 'en_name' => 'x', 'email' => 'c@example.test', 'user_id' => $this->stranger, 'chairman_name' => 'x', 'chairman_phone' => '1',
            'ar_address' => 'x', 'en_address' => 'x', 'location' => 'x', 'status' => 'active',
        ]);
        ScMeeting::create(['service_committee_id' => $committee->id, 'day_id' => $day->id, 'week_number' => 1, 'time' => '18:00']);

        $body = fn (string $name) => ServiceBody::create([
            'ar_name' => $name, 'en_name' => $name, 'description' => 'x', 'day_id' => $day->id, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'x',
        ]);
        $this->bodies = ['own' => $body('Own'), 'other' => $body('Else')];

        $group = fn (string $name, ServiceBody $body) => Group::create([
            'ar_name' => $name, 'en_name' => $name, 'ar_gsr_name' => 'x', 'en_gsr_name' => 'x', 'phone' => '1', 'user_id' => $this->stranger,
            'service_body_id' => $body->id, 'neighborhood_id' => $area->id, 'ar_address' => 'x', 'en_address' => 'x', 'group_type' => 'Males', 'location' => 'https://maps.google.com/x',
        ]);
        $this->groups = ['own' => $group('ZZOWN', $this->bodies['own']), 'body' => $group('ZZBODY', $this->bodies['own']), 'other' => $group('ZZOTHER', $this->bodies['other'])];
        $this->online = DirectOnlineGroup::create(['ar_name' => 'ZZONLINE', 'en_name' => 'ZZONLINE', 'location' => 'https://zoom.us/j/1', 'phone' => '1', 'user_id' => $this->stranger]);

        foreach ($this->groups as $one) {
            Agenda::create([
                'group_id' => $one->id, 'agenda_date' => now()->subMonths(2), 'service_position' => 'GSR', 'recovery_atmosphere' => 'x', 'trusted_servants' => 'x',
                'financial_issues' => 'x', 'other_topics' => [], 'recovery_meetings_changes' => false,
            ]);
        }
        foreach ([...array_values($this->groups), $this->online] as $one) {
            Meeting::create([
                'group_id' => $one instanceof Group ? $one->id : null, 'direct_online_group_id' => $one instanceof Group ? null : $one->id, 'day_id' => $day->id, 'topic_id' => 6,
                'start_time' => '18:00', 'end_time' => '19:00', 'type' => 'open', 'lang' => 'arabic', 'status' => 'available', 'recurrence' => ['weekly'], 'notes' => 'BEFORE',
            ]);
        }
    }

    /** Gives the person the group or service body of the case. */
    protected function place(?User $user, string $position): void
    {
        if ($user && $position === 'group') {
            $this->groups['own']->update(['user_id' => $user->id]);
        }
        if ($user && $position === 'service body') {
            $user->forceFill(['service_body_id' => $this->bodies['own']->id])->save();
        }
    }

    /** The record a page is about. */
    private function record(string $page, ?User $user, string $whose, string $state): Model
    {
        $body = $this->bodies[$whose === 'other' ? 'other' : 'own'];

        return match (true) {
            str_contains($page, 'service-body-agendas') => $this->serviceBodyAgenda($body, $state),
            str_contains($page, 'change-requests') => ChangeRequest::create([
                'user_id' => $whose === 'own' && $user ? $user->id : $this->stranger, 'request_type' => 'general', 'subject' => 'x', 'description' => 'x',
                'status' => $state ?: 'pending', 'attachment_path' => 'change_requests_attachments/a.pdf',
            ]),
            str_contains($page, 'direct-online-group') => $this->online,
            str_contains($page, 'neighborhood') => Neighborhood::firstOrFail(),
            str_contains($page, 'sc-meetings') => ScMeeting::firstOrFail(),
            str_starts_with($page, 'serviceBody'), str_contains($page, 'service-bodies') => $body,
            str_contains($page, 'agenda') => $this->groups[$whose]->agendas()->firstOrFail(),
            str_contains($page, 'city'), str_contains($page, 'cities') => City::firstOrFail(),
            str_contains($page, 'days') => Day::firstOrFail(),
            str_contains($page, 'topic') => Topic::firstOrFail(),
            str_contains($page, 'option') => Option::firstOrFail(),
            str_contains($page, 'group.') || str_contains($page, 'groups.') || $page === 'searches.meeting' => $this->groups[$whose],
            $whose === 'online' => $this->online->meetings()->firstOrFail(),
            default => $this->groups[$whose]->meetings()->firstOrFail(),
        };
    }

    private function serviceBodyAgenda(ServiceBody $body, string $state): ServiceBodyAgenda
    {
        // Approved agendas open to everyone on the 10th, of the next month at the latest.
        $agenda = ServiceBodyAgenda::create([
            'service_body_id' => $body->id, 'agenda_date' => now(), 'meeting_date' => now()->startOfMonth()->addMonths($state === 'released' ? -3 : 1),
            'groups_joined' => [], 'body' => [['headline' => 'x', 'content' => 'BEFORE']],
            'status' => match ($state) {
                'released' => 'approved', '', 'approve', 'file' => 'draft', default => $state
            },
        ]);
        Storage::disk('storagebox')->put('agenda_attachments/a.pdf', 'x');
        ServiceBodyAgendaAttachment::create([
            'service_body_agenda_id' => $agenda->id, 'file_path' => 'agenda_attachments/a.pdf', 'original_name' => 'a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1,
        ]);

        return $agenda;
    }

    /** "yes", or "no" (refused, sent to sign in, or told why not). Anything else fails the test. */
    protected function attempt(?User $user, string $case): string
    {
        [$page, $position, $about] = array_pad(explode(' | ', $case), 3, '');
        [$whose, $state] = array_pad(explode(', ', $about), 2, '');
        DB::beginTransaction();
        try {
            $this->place($user, $position);
            Storage::put('change_requests_attachments/a.pdf', 'x');
            $record = $this->record($page, $user, $whose ?: 'other', $state);
            if (str_ends_with($page, '.restore')) {
                $record->delete();
            }
            $this->app['session.store']->flush();
            $this->app['auth']->forgetGuards();

            $response = $this->request($user, $page, $record, $whose ?: 'other', $state);

            return $this->outcome($response, $user, $page, $about !== '', $record, $state);
        } finally {
            DB::rollBack();
            foreach ([...array_values($this->groups), ...array_values($this->bodies), $this->online] as $model) {
                $model->refresh();
            }
        }
    }

    protected static function route(string $page): RouteDefinition
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (self::pageOf($route) === $page) {
                return $route;
            }
        }
        self::fail("No such page: $page");
    }

    /** Its name, or its method and address when it has none of its own. */
    private static function pageOf(RouteDefinition $route): string
    {
        return in_array($route->getName(), [null, 'api.v1.'], true) ? $route->methods()[0].' '.$route->uri() : $route->getName();
    }

    private function request(?User $user, string $page, Model $record, string $whose, string $state): TestResponse
    {
        $route = self::route($page);
        $isApi = str_contains($page, 'api');
        $group = $this->groups[$whose] ?? null;
        $body = $this->bodies[$whose === 'other' ? 'other' : 'own'];
        $other = $this->groups['other'];
        $name = ['ar_name' => 'تجربة', 'en_name' => self::MARK];
        $day = Day::value('id');

        $agenda = [
            'agenda_date' => now()->toDateString(), 'service_position' => 'GSR', 'submitter_name' => self::MARK, 'recovery_atmosphere' => 'x',
            'trusted_servants' => 'x', 'financial_issues' => 'x', 'group_id' => $record->group_id,
        ];
        $meeting = [
            'day_id' => $day, 'start_time' => '18:00', 'end_time' => '19:00', 'type' => 'open', 'lang' => 'arabic', 'status' => 'available', 'recurrence' => ['weekly'], 'notes' => self::MARK,
        ] + ($whose === 'online' ? ['direct_online_group_id' => $this->online->id] : ['group_id' => $state === 'moved' ? $other->id : $group?->id]);
        $groupInput = $name + [
            'ar_gsr_name' => 'تجربة', 'en_gsr_name' => 'abc', 'phone' => '1', 'user_id' => $state === 'handed over' ? $this->stranger : $group?->user_id, 'ar_address' => 'abc', 'en_address' => 'abc',
            'group_type' => 'Males', 'service_body_id' => $group?->service_body_id, 'neighborhood_id' => $group?->neighborhood_id,
        ];
        $input = match ($page) {
            'agenda.create' => ['group_id' => $group->id],
            'agenda.store', 'api.v1.agendas.store', 'api.v1.agendas.update' => $agenda,
            'groups-agendas.exportPdf', 'groups-agendas.bulk_delete', 'serviceBody.agendas.exportPdf' => ['agenda_ids' => $record instanceof Agenda ? [$record->id] : Agenda::pluck('id')->all()],
            'service-body-agendas.store', 'service-body-agendas.update', 'api.v1.service-body-agendas.store', 'api.v1.service-body-agendas.update' => [
                'service_body_id' => $body->id, 'meeting_date' => now()->toDateString(), 'sections' => [['headline' => 'x', 'content' => self::MARK]], 'status' => $state === 'approve' ? 'approved' : 'draft',
            ],
            'group.store', 'group.update', 'api.v1.groups.store', 'api.v1.groups.update' => $groupInput,
            'group.meetings.update' => ['meetings' => [array_diff_key($meeting, ['group_id' => 1])]],
            'meeting.store', 'meeting.update', 'api.v1.meetings.store', 'api.v1.meetings.update' => $meeting,
            'direct-online-group.store', 'direct-online-group.update', 'api.v1.direct-online-groups.store', 'api.v1.direct-online-groups.update' => $name + ['location' => 'https://zoom.us/j/1', 'phone' => '1'],
            'serviceBody.store', 'serviceBody.update', 'api.v1.service-bodies.store', 'api.v1.service-bodies.update' => $name + ['description' => 'x', 'day_id' => $day, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'x'],
            'api.v1.sc-meetings.store', 'api.v1.sc-meetings.update' => ['service_committee_id' => ServiceCommittee::value('id'), 'day_id' => $day, 'week_number' => 2, 'time' => '18:00', 'notes' => self::MARK],
            'change-requests.store', 'api.v1.change-requests.store' => ['request_type' => 'general', 'subject' => self::MARK, 'description' => 'x'],
            'change-requests.update-status', 'PATCH api/v1/change-requests/{changeRequest}/status' => ['status' => 'rejected'],
            'meetings.export.download' => ['export_type' => 'cities', 'cities' => [City::value('id')], 'fields' => ['group']],
            default => preg_match('/\.(store|update)$/', $page) ? $name + ['name' => self::MARK, 'description' => 'x', 'city_id' => City::value('id')] : [],
        };
        if ($user) {
            $isApi ? Sanctum::actingAs($user->fresh()) : $this->actingAs($user->fresh());
        }
        $parameters = $route->parameterNames();
        $id = str_contains($page, 'ttachment') && $record instanceof ServiceBodyAgenda ? $record->attachments()->value('id') : $record->getKey();
        $url = $route->getName() && $route->getName() !== 'api.v1.' ? route($page, $parameters ? [$id] : []) : '/'.str_replace("{{$parameters[0]}}", (string) $id, $route->uri());
        $wantsData = $isApi || in_array($page, ['group.index', 'meeting.index'], true);

        return $this->call($route->methods()[0], $url, $input, server: $wantsData ? ['HTTP_ACCEPT' => 'application/json'] : []);
    }

    private function outcome(TestResponse $response, ?User $user, string $page, bool $isAboutRecord, Model $record, string $state): string
    {
        $status = $response->getStatusCode();
        if (in_array($status, [401, 403], true) || (! $user && $response->isRedirect())) {
            return 'no';
        }
        // Approving without the right to is refused as a status that cannot be chosen.
        if ($state === 'approve' && ($status === 422 ? array_keys($response->json('errors')) : session('errors')?->keys()) === ['status']) {
            return 'no';
        }
        if ($status >= 400 || session('errors')) {
            return "unexpected: $status ".json_encode(session('errors')?->all() ?? substr((string) $response->getContent(), 0, 300));
        }

        $listed = fn (iterable $items) => collect($items)->contains('id', $record->getKey());
        $saved = $record->newQueryWithoutScopes()->find($record->getKey());
        $isNew = fn (string $column) => $record->newQuery()->where($column, self::MARK)->exists();
        $sbStatus = $state === 'approve' ? 'approved' : 'draft';
        $happened = match (true) {
            in_array($page, ['group.index', 'meeting.index'], true), str_starts_with($page, 'api.') && str_ends_with($page, '.index') => ! $isAboutRecord || $listed($response->json('data')),
            $page === 'groups-agendas.archive' => ! $isAboutRecord || $listed(collect($response->viewData('archive'))->flatten(2)),
            $page === 'service-body-agendas.index' => ! $isAboutRecord || $listed($response->viewData('agendas')->items()),
            $page === 'service-body-agendas.archive' => ! $isAboutRecord || str_contains(json_encode($response->viewData('archiveTree')), $state === 'file' ? "old_{$record->serviceBody->en_name}.pdf" : "\"db_agenda_id\":{$record->getKey()}"),
            $page === 'change-requests.index' => ! $isAboutRecord || $listed($response->viewData('changeRequests')->items()),
            $page === 'serviceBody.agendas' => $response->viewData('agendas')->isNotEmpty(),
            in_array($page, ['agenda.store', 'api.v1.agendas.store'], true) => $isNew('submitter_name'),
            $page === 'api.v1.agendas.update' => $saved->submitter_name === self::MARK,
            str_contains($page, 'service-body-agendas.store') => $record->newQuery()->where('body', 'like', '%'.self::MARK.'%')->where('status', $sbStatus)->exists(),
            str_contains($page, 'service-body-agendas.update') => $saved->body[0]['content'] === self::MARK && $saved->status === $sbStatus,
            $page === 'service-body-agendas.approve' => $saved->status === 'approved',
            $page === 'service-body-agendas.returnToDraft' => $saved->status === 'draft',
            $page === 'service-body-agendas.deleteAttachment' => $saved->attachments()->doesntExist(),
            str_contains($page, 'change-requests.store') => $isNew('subject'),
            str_contains($page, 'status') => $saved->status === 'rejected',
            $page === 'group.meetings.update', str_contains($page, 'meeting') && str_ends_with($page, '.store') => ($record instanceof ScMeeting ? $record->newQuery() : Meeting::query())->where('notes', self::MARK)->exists(),
            str_contains($page, 'meeting') && str_ends_with($page, '.update') => $saved->notes === self::MARK && ($state !== 'moved' || $saved->group_id === $this->groups['other']->id),
            str_ends_with($page, '.store') => $isNew($record instanceof Day ? 'name' : 'en_name'),
            $state === 'handed over' => $saved->user_id === $this->stranger,
            str_ends_with($page, '.update') => in_array(self::MARK, [$saved->en_name, $saved->name], true),
            str_ends_with($page, 'destroy'), $page === 'groups-agendas.bulk_delete' => $record->newQuery()->whereKey($record->getKey())->doesntExist(),
            str_ends_with($page, '.restore') => $record->newQuery()->whereKey($record->getKey())->exists(),
            default => $response->isOk(),
        };

        // Lists answer "not in it"; other pages say why on the page they return to.
        return match (true) {
            $happened => 'yes',
            session()->has('error') || str_ends_with($page, '.index') || str_ends_with($page, '.archive') => 'no',
            $state === 'handed over' => 'no', // The rest is saved; the new account is left out.
            default => "nothing happened: $status",
        };
    }

    /**
     * Someone with no role and only these permissions can do exactly what the role can.
     *
     * @param  list<string>  $except  cases that stay with the role
     */
    protected function assertOpensWhatTheRoleCan(string $role, array $except, string ...$permissions): void
    {
        $expected = [];
        foreach (static::CAN as $page => $cases) {
            foreach ($cases as $case => $can) {
                if (is_array($can) && in_array($role, $can, true) !== in_array(LiveRoles::NO_ROLE, $can, true)) {
                    $expected[] = "$page | $case".(in_array($role, $can, true) ? '' : ': no');
                }
            }
        }

        $this->assertNotEmpty($expected);
        $this->assertSame([], array_diff($except, $expected));
        $this->assertSame(array_values(array_diff($expected, $except)), $this->openedBy(...$permissions), $role);
    }

    /**
     * What someone with no role can do once they hold these permissions, and could not before.
     *
     * @return list<string>
     */
    protected function openedBy(string ...$permissions): array
    {
        $user = User::factory()->create()->givePermissionTo(array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), $permissions));

        $opened = [];
        foreach (static::CAN as $page => $cases) {
            foreach ($cases as $case => $can) {
                $before = is_string($can) || in_array(LiveRoles::NO_ROLE, $can, true) ? 'yes' : 'no';
                $now = $this->attempt($user->fresh(), "$page | $case");
                if ($now !== $before) {
                    $opened[] = "$page | $case".($now === 'yes' ? '' : ": $now");
                }
            }
        }

        return $opened;
    }

    /**
     * The links of the side menu each person sees; those who see none are left out.
     *
     * @param  array<string, string>  $links  name => address
     * @return array<string, array<string, string>> position => person => names
     */
    protected function menu(array $links): array
    {
        $seen = [];
        foreach (['nothing', 'group', 'service body'] as $position) {
            foreach ($this->people as $person => $id) {
                DB::beginTransaction();
                $this->place(User::findOrFail($id), $position);
                $this->app['auth']->forgetGuards();
                $this->actingAs(User::findOrFail($id));
                $menu = Blade::render('<x-side-bar/>');
                $seen[$position][$person] = implode(', ', array_keys(array_filter($links, fn (string $url) => str_contains($menu, 'href="'.$url.'"'))));
                DB::rollBack();
                $this->groups['own']->refresh();
            }
        }

        return array_map(array_filter(...), $seen);
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return array_combine(array_keys(static::CAN), array_map(fn (string $page) => [$page], array_keys(static::CAN)));
    }

    #[DataProvider('pages')]
    public function test_who_can(string $page): void
    {
        $expected = $actual = [];
        foreach (static::CAN[$page] as $case => $can) {
            $expected["$case: guest"] = $can === self::ANYONE || (is_array($can) && in_array(self::GUEST, $can, true)) ? 'yes' : 'no';
            $actual["$case: guest"] = $this->attempt(null, "$page | $case");
            foreach ($this->people as $person => $id) {
                $expected["$case: $person"] = is_string($can) || in_array($person, $can, true) ? 'yes' : 'no';
                $actual["$case: $person"] = $this->attempt(User::findOrFail($id), "$page | $case");
            }
        }

        $this->assertSame($expected, $actual);
        $this->assertSame([], LiveRoles::differences(), 'A permission would answer differently.');
    }

    public function test_every_page_in_this_area_is_covered(): void
    {
        $pages = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (preg_match(static::CONTROLLERS, $route->getActionName())) {
                $pages[] = self::pageOf($route);
            }
        }

        $this->assertEqualsCanonicalizing(array_values(array_unique($pages)), array_keys(static::CAN));
    }
}
