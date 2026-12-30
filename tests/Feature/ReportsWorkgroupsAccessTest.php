<?php

namespace Tests\Feature;

use App\Models\CommitteeReport;
use App\Models\CommitteeReportAttachment;
use App\Models\ServiceCommittee;
use App\Models\User;
use App\Services\OneDriveSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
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
use Tests\Support\LiveRoles;
use Tests\TestCase;

/**
 * What each role can do with committee reports, their archive, committees and
 * workgroups, recorded on 31 December 2026 before permissions replace role
 * names there. It describes what the site does, not what it should do: a
 * failure means someone gained or lost access.
 *
 * Here access also depends on the committee or workgroup a person runs, so a
 * case is "page | position | whose record, its state":
 * - position: "no committee", "committee" (runs one) or "workgroup" (runs one)
 * - whose: "own", "child" (a workgroup of their committee), "parent" (the
 *   committee of their workgroup), "other", "other child", "rsc", "rsc child"
 *
 * Every request carries valid input, so "can" means the action really happened.
 */
class ReportsWorkgroupsAccessTest extends TestCase
{
    use RefreshDatabase;

    protected const ANYONE = 'anyone, signed in or not';

    protected const SIGNED_IN = 'anyone signed in';

    protected const NOBODY = [];

    protected const SUPER_ADMIN = ['super admin'];

    protected const RSC = ['super admin', 'rsc'];

    /** The pages for managing workgroups ask for one of these roles, whatever committee the person runs. */
    protected const WORKGROUP_PAGES = ['super admin', 'Committees', 'rsc', 'Workgroups'];

    /** "RSC" always acts for the RSC's own committee, never for another one assigned to it. */
    protected const ALL_BUT_RSC = ['super admin', 'gsr', 'Committees', 'ServiceBody', 'Phoneline', 'Form Builder', 'Store Manager', 'Lit User', 'Treasurer', 'Workgroups', 'no role'];

    /** Groups and service bodies wait for the release day; everyone else signed in does not. */
    protected const NOT_WAITING = ['super admin', 'Committees', 'Phoneline', 'rsc', 'Form Builder', 'Store Manager', 'Lit User', 'Treasurer', 'Workgroups', 'no role'];

    /** Groups and service bodies get the list of released reports instead of their committee's. */
    protected const COMMITTEE_LIST = ['super admin', 'Committees', 'Phoneline', 'Form Builder', 'Store Manager', 'Lit User', 'Treasurer', 'Workgroups', 'no role'];

    /** @var array<string, array<string, string|list<string>>> page => case => who can */
    protected const CAN = [
        'committee-reports.index' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::RSC,
            'no committee | other, approved' => self::RSC,
            'no committee | other, released' => ['super admin', 'gsr', 'ServiceBody', 'rsc'],
            'committee | own, draft' => self::COMMITTEE_LIST,
            'committee | child, draft' => self::COMMITTEE_LIST,
            'committee | other, draft' => self::SUPER_ADMIN,
            'workgroup | own, draft' => self::COMMITTEE_LIST,
            'no committee' => ['super admin', 'gsr', 'ServiceBody', 'rsc'],
            'committee' => self::SIGNED_IN,
            'workgroup' => self::SIGNED_IN,
        ],
        'committee-reports.show' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::NOT_WAITING,
            'no committee | other, approved' => self::NOT_WAITING,
            'no committee | other, released' => self::SIGNED_IN,
            'committee | own, draft' => self::ALL_BUT_RSC,
            'committee | child, draft' => self::ALL_BUT_RSC,
            'committee | other, draft' => self::SUPER_ADMIN,
            'committee | other, approved' => self::NOT_WAITING,
            'workgroup | own, draft' => self::ALL_BUT_RSC,
            'workgroup | parent, draft' => self::SUPER_ADMIN,
            'no committee | rsc, draft' => self::SUPER_ADMIN,
        ],
        'committee-reports.archive' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::NOT_WAITING,
            'no committee | other, approved' => self::NOT_WAITING,
            'no committee | other, released' => self::SIGNED_IN,
            'committee | own, draft' => self::ALL_BUT_RSC,
            'committee | child, draft' => self::SUPER_ADMIN,
            'committee | other, draft' => self::SUPER_ADMIN,
            'workgroup | own, draft' => self::ALL_BUT_RSC,
            'no committee' => self::SIGNED_IN,
        ],
        'api.v1.committee-reports.index' => [
            'no committee' => self::RSC,
            'committee' => self::SIGNED_IN,
            'workgroup' => self::SIGNED_IN,
            'no committee | other, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::RSC,
            'no committee | other, approved' => self::RSC,
            'no committee | other, released' => self::RSC,
            'committee | own, draft' => self::ALL_BUT_RSC,
            'committee | child, draft' => self::ALL_BUT_RSC,
            'committee | other, draft' => self::SUPER_ADMIN,
            'workgroup | own, draft' => self::ALL_BUT_RSC,
        ],
        'api.v1.committee-reports.show' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::RSC,
            'no committee | other, approved' => self::RSC,
            'no committee | other, released' => ['super admin', 'ServiceBody', 'rsc'],
            'committee | own, draft' => self::ALL_BUT_RSC,
            'committee | child, draft' => self::ALL_BUT_RSC,
            'committee | other, draft' => self::SUPER_ADMIN,
            'workgroup | own, draft' => self::ALL_BUT_RSC,
        ],
        'committee-reports.pdf' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::NOT_WAITING,
            'no committee | other, approved' => self::NOT_WAITING,
            'committee | own, draft' => self::ALL_BUT_RSC,
            'committee | child, draft' => self::ALL_BUT_RSC,
        ],
        'committee-reports.exportPdf' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::NOT_WAITING,
            'no committee | other, approved' => self::NOT_WAITING,
            'committee | own, draft' => self::ALL_BUT_RSC,
            'committee | child, draft' => self::SUPER_ADMIN,
        ],
        'committee-reports.downloadAttachment' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::NOT_WAITING,
            'no committee | other, approved' => self::NOT_WAITING,
            'committee | own, draft' => self::ALL_BUT_RSC,
            'committee | child, draft' => self::ALL_BUT_RSC,
        ],
        'committee-reports.create' => [
            'no committee' => self::RSC,
            'committee' => self::SIGNED_IN,
            'workgroup' => self::SIGNED_IN,
        ],
        'committee-reports.store' => [
            'no committee' => self::RSC,
            'committee | own' => self::SIGNED_IN,
            'committee | own, approve' => self::SIGNED_IN,
            'workgroup | own' => self::SIGNED_IN,
        ],
        'api.v1.committee-reports.store' => [
            'no committee' => self::RSC,
            'committee | own' => self::SIGNED_IN,
            'committee | other' => self::RSC,
            'committee | own, approve' => self::SIGNED_IN,
            'workgroup | own' => self::SIGNED_IN,
        ],
        'committee-reports.edit' => [
            'no committee | other, draft' => self::RSC,
            'no committee | other, submitted' => self::RSC,
            'committee | own, draft' => self::SIGNED_IN,
            'committee | own, submitted' => self::RSC,
            'committee | child, draft' => self::RSC,
            'committee | other, draft' => self::RSC,
            'workgroup | own, draft' => self::SIGNED_IN,
        ],
        'committee-reports.update' => [
            'no committee | other, draft' => self::RSC,
            'no committee | other, submitted' => self::RSC,
            'committee | own, draft' => self::SIGNED_IN,
            'committee | own, submitted' => self::RSC,
            'committee | child, draft' => self::RSC,
            'committee | other, draft' => self::RSC,
            'committee | own, approve' => self::SIGNED_IN,
            'workgroup | own, draft' => self::SIGNED_IN,
        ],
        'api.v1.committee-reports.update' => [
            'no committee | other, draft' => self::RSC,
            'no committee | other, submitted' => self::RSC,
            'committee | own, draft' => self::SIGNED_IN,
            'committee | own, submitted' => self::RSC,
            'committee | child, draft' => self::RSC,
            'committee | other, draft' => self::RSC,
            'committee | own, approve' => self::SIGNED_IN,
            'workgroup | own, draft' => self::SIGNED_IN,
        ],
        'committee-reports.destroy' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'committee | own, draft' => self::SUPER_ADMIN,
            'no committee | other, submitted' => self::NOBODY,
        ],
        'api.v1.committee-reports.destroy' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'committee | own, draft' => self::SUPER_ADMIN,
        ],
        'committee-reports.restore' => [
            'no committee | other, draft' => self::SUPER_ADMIN,
            'committee | own, draft' => self::SUPER_ADMIN,
        ],
        'committee-reports.send' => [
            'no committee | other, draft' => self::RSC,
            'committee | own, draft' => self::SIGNED_IN,
            'committee | other, draft' => self::RSC,
            'committee | child, draft' => self::NOBODY,
            'workgroup | own, draft' => self::NOBODY,
        ],
        'committee-reports.deleteAttachment' => [
            'no committee | other, draft' => self::NOBODY,
            'committee | own, draft' => self::ALL_BUT_RSC,
            'committee | own, submitted' => self::NOBODY,
            'committee | child, draft' => self::NOBODY,
            'workgroup | own, draft' => self::ALL_BUT_RSC,
            'no committee | rsc, draft' => ['rsc'],
        ],
        'committee-reports.approveAndSend' => [
            'no committee | other, submitted' => self::RSC,
            'committee | own, submitted' => self::RSC,
        ],
        'committee-reports.returnToDraft' => [
            'no committee | other, submitted' => self::RSC,
            'committee | own, submitted' => self::RSC,
        ],
        'committee-reports.logs' => [
            'no committee' => self::SUPER_ADMIN,
            'committee' => self::SUPER_ADMIN,
        ],
        'committee-reports.archive.syncStatus' => ['no committee' => self::SIGNED_IN],
        'committee-reports.archive.downloadZip' => ['no committee' => self::SIGNED_IN],
        'committee-reports.downloadStorageboxFile' => ['no committee' => self::SIGNED_IN],
        'committee-reports.archive.onedriveConnect' => ['no committee' => self::RSC],
        'committee-reports.archive.onedriveToken' => ['no committee' => self::RSC],
        'committee-reports.archive.sync' => ['no committee' => self::RSC],
        'committee-reports.archive.upload' => ['no committee' => self::RSC],
        'committee-reports.archive.createFolder' => ['no committee' => self::RSC],
        'committee-reports.archive.rename' => ['no committee' => self::RSC],
        'committee-reports.archive.delete' => ['no committee' => self::RSC],
        'reports.guide' => ['no committee' => self::SIGNED_IN],
        'reports.guide.public' => ['no committee' => self::SIGNED_IN],
        'workgroup.index' => [
            'no committee' => ['super admin', 'Committees', 'rsc'],
            'committee' => self::WORKGROUP_PAGES,
            'workgroup' => self::WORKGROUP_PAGES,
        ],
        'workgroup.create' => [
            'no committee' => self::RSC,
            'committee' => self::WORKGROUP_PAGES,
            'workgroup' => self::WORKGROUP_PAGES,
        ],
        'workgroup.store' => [
            'no committee' => self::RSC,
            'committee | own' => self::WORKGROUP_PAGES,
            'workgroup | own' => self::WORKGROUP_PAGES,
        ],
        'workgroup.show' => [
            'no committee | other child' => self::SUPER_ADMIN,
            'committee | child' => self::WORKGROUP_PAGES,
            'committee | other child' => self::SUPER_ADMIN,
            'workgroup | own' => self::WORKGROUP_PAGES,
            'no committee | rsc child' => self::RSC,
        ],
        'workgroup.edit' => [
            'no committee | other child' => self::SUPER_ADMIN,
            'committee | child' => self::WORKGROUP_PAGES,
            'committee | other child' => self::SUPER_ADMIN,
            'workgroup | own' => self::WORKGROUP_PAGES,
            'no committee | rsc child' => self::RSC,
        ],
        'workgroup.update' => [
            'no committee | other child' => self::SUPER_ADMIN,
            'committee | child' => self::WORKGROUP_PAGES,
            'committee | other child' => self::SUPER_ADMIN,
            'workgroup | own' => self::WORKGROUP_PAGES,
            'no committee | rsc child' => self::RSC,
        ],
        'workgroup.destroy' => [
            'no committee | other child' => self::SUPER_ADMIN,
            'committee | child' => self::WORKGROUP_PAGES,
            'committee | other child' => self::SUPER_ADMIN,
            'workgroup | own' => self::SUPER_ADMIN,
            'no committee | rsc child' => self::RSC,
        ],
        'api.v1.workgroups.index' => ['no committee' => self::ANYONE],
        'api.v1.workgroups.show' => [
            'no committee | other child' => self::ANYONE,
        ],
        'api.v1.workgroups.store' => [
            'no committee' => self::SUPER_ADMIN,
            'committee | own' => self::ALL_BUT_RSC,
            'committee | other' => self::SUPER_ADMIN,
            'workgroup | own' => self::SUPER_ADMIN,
            'no committee | rsc' => self::RSC,
        ],
        'api.v1.workgroups.update' => [
            'no committee | other child' => self::SUPER_ADMIN,
            'committee | child' => ['super admin', 'gsr', 'Committees', 'ServiceBody', 'Phoneline', 'Form Builder', 'Store Manager', 'Lit User', 'Treasurer', 'no role'],
            'committee | other child' => self::SUPER_ADMIN,
            'workgroup | own' => ['super admin', 'Workgroups'],
            'no committee | rsc child' => self::RSC,
        ],
        'api.v1.workgroups.destroy' => [
            'no committee | other child' => self::SUPER_ADMIN,
            'committee | child' => self::ALL_BUT_RSC,
            'committee | other child' => self::SUPER_ADMIN,
            'workgroup | own' => self::SUPER_ADMIN,
            'no committee | rsc child' => self::RSC,
        ],
        'serviceCommittee.index' => ['no committee' => self::SUPER_ADMIN],
        'serviceCommittee.create' => ['no committee' => self::SUPER_ADMIN],
        'serviceCommittee.store' => ['no committee' => self::SUPER_ADMIN],
        'serviceCommittee.show' => [
            'no committee | other' => self::SUPER_ADMIN,
            'committee | own' => self::SIGNED_IN,
            'committee | child' => self::SIGNED_IN,
            'committee | other' => self::SUPER_ADMIN,
            'workgroup | own' => self::SIGNED_IN,
            'workgroup | parent' => self::SUPER_ADMIN,
            'no committee | rsc' => self::RSC,
            'no committee | rsc child' => self::RSC,
        ],
        'serviceCommittee.edit' => [
            'no committee | other' => self::SUPER_ADMIN,
            'committee | own' => self::SIGNED_IN,
            'no committee | rsc' => self::RSC,
        ],
        'serviceCommittee.update' => [
            'no committee | other' => self::SUPER_ADMIN,
            'committee | own' => self::SIGNED_IN,
            'committee | child' => self::SIGNED_IN,
            'committee | other' => self::SUPER_ADMIN,
            'workgroup | own' => self::SIGNED_IN,
            'workgroup | parent' => self::SUPER_ADMIN,
            'no committee | rsc' => self::RSC,
            'no committee | rsc child' => self::RSC,
        ],
        'serviceCommittee.destroy' => [
            'no committee | other' => self::SUPER_ADMIN,
            'committee | own' => self::SUPER_ADMIN,
        ],
        'api.v1.service-committees.index' => ['no committee' => self::ANYONE],
        'api.v1.service-committees.show' => ['no committee' => self::ANYONE],
        'api.v1.service-committees.store' => ['no committee' => self::SUPER_ADMIN],
        'api.v1.service-committees.update' => [
            'no committee | other' => self::SUPER_ADMIN,
            'committee | own' => self::SIGNED_IN,
            'committee | child' => self::SIGNED_IN,
            'committee | other' => self::SUPER_ADMIN,
            'workgroup | own' => self::SIGNED_IN,
            'workgroup | parent' => self::SUPER_ADMIN,
            'no committee | rsc' => self::RSC,
            'no committee | rsc child' => self::RSC,
        ],
        'api.v1.service-committees.destroy' => [
            'no committee | other' => self::SUPER_ADMIN,
            'committee | own' => self::SUPER_ADMIN,
        ],
        'frontend.comms' => ['no committee' => self::ANYONE],
    ];

    /** @var array<string, array<string, string>> position => person => links in the side menu */
    protected const MENU = [
        'no committee' => [
            'super admin' => 'reports, archive, guide, committees, workgroups',
            'gsr' => 'reports, archive, guide',
            'Committees' => 'archive, guide',
            'ServiceBody' => 'reports, archive, guide',
            'Phoneline' => 'archive, guide',
            'rsc' => 'reports, archive, guide, workgroups',
            'Form Builder' => 'archive, guide',
            'Store Manager' => '',
            'Lit User' => 'archive, guide',
            'Treasurer' => 'archive, guide',
            'Workgroups' => 'archive, guide',
            'no role' => 'archive, guide',
        ],
        'committee' => [
            'super admin' => 'reports, archive, guide, committees, workgroups',
            'gsr' => 'reports, archive, guide',
            'Committees' => 'reports, archive, guide, workgroups, my committee',
            'ServiceBody' => 'reports, archive, guide',
            'Phoneline' => 'reports, archive, guide',
            'rsc' => 'reports, archive, guide, workgroups, my committee',
            'Form Builder' => 'reports, archive, guide',
            'Store Manager' => '',
            'Lit User' => 'reports, archive, guide',
            'Treasurer' => 'reports, archive, guide',
            'Workgroups' => 'reports, archive, guide',
            'no role' => 'reports, archive, guide',
        ],
        'workgroup' => [
            'super admin' => 'reports, archive, guide, committees, workgroups',
            'gsr' => 'reports, archive, guide',
            'Committees' => 'reports, archive, guide, workgroups, my committee',
            'ServiceBody' => 'reports, archive, guide',
            'Phoneline' => 'reports, archive, guide',
            'rsc' => 'reports, archive, guide, workgroups, my committee',
            'Form Builder' => 'reports, archive, guide',
            'Store Manager' => '',
            'Lit User' => 'reports, archive, guide',
            'Treasurer' => 'reports, archive, guide',
            'Workgroups' => 'reports, archive, guide, my workgroup',
            'no role' => 'reports, archive, guide',
        ],
    ];

    private const MARK = 'TESTED';

    private const RSC_COMMITTEE = 83;

    /** @var array<string, int> */
    protected array $people = [];

    private int $stranger;

    /** @var array<string, true> calls that reached OneDrive's stand-in */
    private array $oneDrive = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        Storage::fake('local');
        Storage::fake('storagebox');
        Queue::fake();
        Notification::fake();
        $this->withoutOneDrive();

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
        $this->stranger = User::factory()->create()->id;
    }

    /** Saving a OneDrive token or syncing would start real background work. */
    private function withoutOneDrive(): void
    {
        $reached = function (string $what, mixed $answer) {
            return function () use ($what, $answer) {
                $this->oneDrive[$what] = true;

                return $answer;
            };
        };
        $this->mock(OneDriveSyncService::class, function ($mock) use ($reached) {
            $mock->shouldReceive('getSyncState')->andReturn(['status' => 'idle']);
            $mock->shouldReceive('getDiagnostics')->andReturn([]);
            $mock->shouldReceive('updateSyncState')->andReturn([]);
            $mock->shouldReceive('buildMicrosoftOAuthUrl')->andReturn('https://login.example.test/');
            $mock->shouldReceive('syncAndIndex')->andReturnUsing($reached('committee-reports.archive.sync', ['message' => 'x']));
            // "Failed" stops the page before it starts the real sync command.
            $mock->shouldReceive('saveTokenAndConfigureRemote')->andReturnUsing($reached('committee-reports.archive.onedriveToken', ['success' => false, 'error' => 'x']));
            $mock->shouldReceive('pushPathToOneDrive', 'deletePathFromOneDrive')->andReturn(true);
        });
    }

    /** @return array{string, string, string, string} page, position, whose, state */
    private static function read(string $case): array
    {
        [$page, $position, $record] = array_pad(explode(' | ', $case), 3, '');
        [$whose, $state] = array_pad(explode(', ', $record), 2, '');

        return [$page, $position ?: 'no committee', $whose ?: 'other', $state];
    }

    private function committee(string $name, ?int $userId = null, ?int $parentId = null, ?int $id = null): ServiceCommittee
    {
        $owner = User::findOrFail($userId ?? User::factory()->create()->id);
        $committee = new ServiceCommittee([
            'ar_name' => $name, 'en_name' => $name, 'email' => $owner->email, 'user_id' => $owner->id, 'parent_id' => $parentId,
            'chairman_name' => 'x', 'chairman_phone' => '1', 'ar_address' => 'x', 'en_address' => 'x', 'location' => 'x', 'status' => 'active',
        ] + ($parentId ? ['workgroup_type' => 'permanent'] : []));
        if ($id) {
            $committee->id = $id;
        }
        $committee->save();

        return $committee;
    }

    /** @return array<string, ServiceCommittee> */
    private function committees(?User $user, string $position): array
    {
        $theirs = $this->committee('Theirs', $position === 'committee' ? $user?->id : null);
        $workgroup = $this->committee('Their workgroup', $position === 'workgroup' ? $user?->id : null, $theirs->id);
        $other = $this->committee('Other');
        $rsc = $this->committee('RSC', id: self::RSC_COMMITTEE);

        return [
            'own' => $position === 'workgroup' ? $workgroup : $theirs,
            'child' => $workgroup,
            'parent' => $theirs,
            'other' => $other,
            'other child' => $this->committee('Other workgroup', parentId: $other->id),
            'rsc' => $rsc,
            'rsc child' => $this->committee('RSC workgroup', parentId: $rsc->id),
        ];
    }

    private function report(ServiceCommittee $committee, string $state): CommitteeReport
    {
        // Approved reports open to groups and service bodies on the 10th of the next month.
        $month = $state === 'released' ? now()->startOfMonth()->subMonths(3) : now()->startOfMonth();
        $report = CommitteeReport::create([
            'service_committee_id' => $committee->id, 'meeting_date' => $month, 'report_date' => $month, 'meeting_day_description' => 'BEFORE',
            'body' => json_encode([['headline' => 'x', 'content' => 'x']]), 'status' => $state === 'released' ? 'approved' : ($state ?: 'draft'),
        ]);
        Storage::put('report_attachments/a.pdf', 'x');
        CommitteeReportAttachment::create([
            'committee_report_id' => $report->id, 'file_path' => 'report_attachments/a.pdf', 'original_name' => 'a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1,
        ]);

        return $report;
    }

    /** "yes", "no" (refused, or told why not), or "sign in". Anything else fails the test. */
    protected function attempt(?User $user, string $case): string
    {
        [$page, $position, $whose, $state] = self::read($case);
        DB::beginTransaction();
        try {
            $this->oneDrive = [];
            $committees = $this->committees($user, $position);
            $report = $this->report($committees[$whose], $state === 'approve' ? 'draft' : $state);
            if ($page === 'committee-reports.restore') {
                $report->delete();
            }
            Storage::disk('storagebox')->deleteDirectory('');
            Storage::disk('storagebox')->put('Archives/Folder/old.txt', 'x');
            $this->app['session.store']->flush();
            $this->app['auth']->forgetGuards();

            $response = $this->request($user, $page, $committees[$whose], $report, $state);

            return $this->outcome($response, $user, $page, $whose !== 'other' || $state !== '', $committees[$whose], $report, $state);
        } finally {
            DB::rollBack();
        }
    }

    private function request(?User $user, string $page, ServiceCommittee $committee, CommitteeReport $report, string $state): TestResponse
    {
        $route = Route::getRoutes()->getByName($page);
        $this->assertNotNull($route, $page);
        $isApi = str_starts_with($page, 'api.');
        $method = $route->methods()[0];

        $record = match (true) {
            str_contains($page, 'ttachment') => $report->attachments()->value('id'),
            str_contains($page, 'committee-reports') => $report->id,
            default => $committee->id,
        };
        $status = $state === 'approve' ? 'approved' : 'draft';
        $chair = ['ar_name' => self::MARK, 'en_name' => self::MARK, 'email' => $committee->email];
        $input = match ($page) {
            'committee-reports.store', 'committee-reports.update' => [
                'service_committee_id' => $committee->id, 'meeting_date' => now()->toDateString(), 'meeting_day_description' => self::MARK,
                'sections' => [['headline' => 'x', 'content' => 'x']], 'status' => $status,
            ],
            'api.v1.committee-reports.store', 'api.v1.committee-reports.update' => [
                'service_committee_id' => $committee->id, 'meeting_date' => now()->toDateString(), 'meeting_day_description' => self::MARK, 'body' => '[]', 'status' => $status,
            ],
            'committee-reports.index' => ['tab' => $committee->isWorkgroup() ? 'workgroups' : 'committee'],
            'committee-reports.exportPdf' => ['report_ids' => [$report->id]],
            'committee-reports.returnToDraft' => ['review_notes' => self::MARK],
            'committee-reports.archive.downloadZip' => ['folder_path' => 'Archives/Folder'],
            'committee-reports.archive.createFolder' => ['parent_path' => 'Archives/Folder', 'folder_name' => 'New'],
            'committee-reports.archive.delete' => ['path' => 'Archives/Folder/old.txt'],
            'committee-reports.archive.rename' => ['path' => 'Archives/Folder/old.txt', 'new_name' => 'new.txt'],
            'committee-reports.archive.upload' => ['target_path' => 'Archives/Folder', 'files' => [UploadedFile::fake()->create('new.txt', 1, 'text/plain')]],
            'committee-reports.archive.onedriveToken' => ['token_json' => '{}'],
            'committee-reports.downloadStorageboxFile' => ['file' => Crypt::encryptString('Archives/Folder/old.txt')],
            'workgroup.store', 'workgroup.update' => $chair + ['parent_id' => $committee->parent_id ?? $committee->id, 'workgroup_type' => 'permanent', 'status' => 'active'],
            'api.v1.workgroups.store', 'api.v1.workgroups.update' => $chair + ['parent_id' => $committee->parent_id ?? $committee->id, 'workgroup_type' => 'standing', 'status' => 'active'],
            'serviceCommittee.store', 'serviceCommittee.update', 'api.v1.service-committees.store', 'api.v1.service-committees.update' => $chair,
            default => [],
        };
        if ($user) {
            $isApi ? Sanctum::actingAs($user->fresh()) : $this->actingAs($user->fresh());
        }

        return $this->call($method, route($page, $route->parameterNames() ? [$record] : []), $input, server: $isApi ? ['HTTP_ACCEPT' => 'application/json'] : []);
    }

    private function outcome(TestResponse $response, ?User $user, string $page, bool $isAboutRecord, ServiceCommittee $committee, CommitteeReport $report, string $state): string
    {
        $status = $response->getStatusCode();
        if ($status === 403) {
            return 'no';
        }
        if ($status === 401 || (! $user && $response->isRedirect() && ! $response->isRedirect(route('committee-reports.index')))) {
            return 'sign in';
        }
        if ($status >= 400 || session('errors')) {
            return "unexpected: $status ".json_encode(session('errors')?->all());
        }

        $saved = CommitteeReport::withTrashed()->find($report->id);
        $disk = Storage::disk('storagebox');
        $newReport = CommitteeReport::where('meeting_day_description', self::MARK)->first();
        $status = $state === 'approve' ? 'approved' : 'draft';
        $happened = match ($page) {
            'committee-reports.index' => ! $isAboutRecord || str_contains($response->getContent(), '"'.route('committee-reports.show', $report->id).'"'),
            'committee-reports.archive' => ! $isAboutRecord || str_contains($response->getContent(), 'BEFORE'),
            'api.v1.committee-reports.index' => ! $isAboutRecord || in_array($report->id, array_column($response->json('data'), 'id'), true),
            'committee-reports.store', 'api.v1.committee-reports.store' => $newReport?->status === $status,
            'committee-reports.update', 'api.v1.committee-reports.update' => $saved->meeting_day_description === self::MARK && $saved->status === $status,
            'committee-reports.destroy', 'api.v1.committee-reports.destroy' => $saved->trashed(),
            'committee-reports.restore' => ! $saved->trashed(),
            'committee-reports.send' => $saved->status === 'submitted',
            'committee-reports.approveAndSend' => $saved->status === 'approved',
            'committee-reports.returnToDraft' => $saved->review_notes === self::MARK,
            'committee-reports.deleteAttachment' => $saved->attachments()->doesntExist(),
            'committee-reports.exportPdf', 'committee-reports.edit' => $response->isOk(),
            'committee-reports.archive.sync', 'committee-reports.archive.onedriveToken' => isset($this->oneDrive[$page]),
            'committee-reports.archive.onedriveConnect' => $response->isRedirect('https://login.example.test/'),
            'committee-reports.archive.upload', 'committee-reports.archive.rename' => $disk->exists('Archives/Folder/new.txt'),
            'committee-reports.archive.createFolder' => $disk->directoryExists('Archives/Folder/New'),
            'committee-reports.archive.delete' => ! $disk->exists('Archives/Folder/old.txt'),
            'workgroup.store', 'serviceCommittee.store', 'api.v1.workgroups.store', 'api.v1.service-committees.store' => ServiceCommittee::where('en_name', self::MARK)->exists(),
            'workgroup.update', 'serviceCommittee.update', 'api.v1.workgroups.update', 'api.v1.service-committees.update' => $committee->fresh()->en_name === self::MARK,
            'workgroup.destroy', 'serviceCommittee.destroy', 'api.v1.workgroups.destroy', 'api.v1.service-committees.destroy' => $committee->fresh() === null,
            default => $response->isOk() || $page === 'workgroup.index',
        };

        // Lists answer "not in it"; other pages say why on the page they return to.
        return match (true) {
            $happened => 'yes',
            session()->has('error') || str_ends_with($page, '.index') || $page === 'committee-reports.archive' => 'no',
            default => 'nothing happened',
        };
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
            $expected["$case: guest"] = $can === self::ANYONE ? 'yes' : 'sign in';
            $actual["$case: guest"] = $this->attempt(null, "$page | $case");
            foreach ($this->people as $person => $id) {
                $expected["$case: $person"] = is_string($can) || in_array($person, $can, true) ? 'yes' : 'no';
                $actual["$case: $person"] = $this->attempt(User::findOrFail($id), "$page | $case");
            }
        }

        $this->assertSame($expected, $actual);
    }

    /** Nothing here asks for a permission yet: holding all of them is the same as having no role. */
    public function test_no_permission_opens_anything_by_itself(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::where('name', '!=', 'manage own forms')->get(), Permission::findOrCreate('manage own forms', 'web'));

        $expected = $actual = [];
        foreach (static::CAN as $page => $cases) {
            foreach ($cases as $case => $can) {
                $expected["$page | $case"] = is_string($can) || in_array(LiveRoles::NO_ROLE, $can, true) ? 'yes' : 'no';
                $actual["$page | $case"] = $this->attempt($user, "$page | $case");
            }
        }

        $this->assertSame($expected, $actual);
    }

    public function test_every_page_in_this_area_is_covered(): void
    {
        $pages = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (preg_match('/\\\\(CommitteeReport\w*|ServiceCommittee|Workgroup)Controller(@|$)/', $route->getActionName())) {
                $pages[] = $route->getName();
            }
        }

        $this->assertEqualsCanonicalizing($pages, array_keys(static::CAN));
    }

    /** The guide opens without signing in only for someone holding its link. */
    public function test_the_guide_opens_for_guests_with_its_link(): void
    {
        $this->get(route('reports.guide.public', ['token' => config('services.reports_guide.token')]))->assertOk();
        $this->get(route('reports.guide.public', ['token' => 'wrong']))->assertRedirect();
    }

    public function test_the_menu_links_each_role_sees(): void
    {
        if (file_exists($helpline = database_path('migrations/2026_12_31_120000_add_helpline_permission.php'))) {
            (require $helpline)->up(); // The side menu asks about it.
        }
        $links = fn (User $user, array $committees): array => array_keys(array_filter([
            'reports' => route('committee-reports.index'), 'archive' => route('committee-reports.archive'), 'guide' => route('reports.guide'),
            'committees' => route('serviceCommittee.index'), 'workgroups' => route('workgroup.index'),
            'my committee' => route('serviceCommittee.show', $committees['own']->id), 'my workgroup' => route('workgroup.show', $committees['own']->id),
        ], function (string $url) use ($user) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($user);

            return str_contains(Blade::render('<x-side-bar/>'), 'href="'.$url.'"');
        }));

        $actual = [];
        foreach (['no committee', 'committee', 'workgroup'] as $position) {
            foreach ($this->people as $person => $id) {
                DB::beginTransaction();
                $actual[$position][$person] = implode(', ', $links(User::findOrFail($id), $this->committees(User::findOrFail($id), $position)));
                DB::rollBack();
            }
        }

        $this->assertSame(static::MENU, $actual);
    }

    /** The forms offer only the committee's own workgroups, but the server accepts any report. */
    public function test_a_committee_can_put_another_committees_report_inside_its_own(): void
    {
        $committee = $this->committees($user = User::findOrFail($this->people['Committees']), 'committee');
        $report = $this->report($committee['other'], 'submitted');

        $this->actingAs($user)->post(route('committee-reports.store'), [
            'meeting_date' => now()->toDateString(), 'meeting_day_description' => self::MARK, 'sections' => [['content' => 'x']], 'status' => 'draft',
            'embedded_workgroup_report_ids' => [$report->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame('embedded', $report->fresh()->status);
    }

    /** The app's public list of workgroups carries more than the public page shows. */
    public function test_what_the_public_list_of_workgroups_says_about_its_account(): void
    {
        $committees = $this->committees(User::findOrFail($this->people['Workgroups']), 'workgroup');

        $workgroup = $this->getJson(route('api.v1.workgroups.show', $committees['own']->id))->assertOk()->json('data');

        // Name, email, last sign-in and roles, without signing in.
        $this->assertSame($committees['own']->email, $workgroup['user']['email']);
        $this->assertSame('Workgroups', $workgroup['user']['roles'][0]['name']);
        foreach (['name', 'last_login_at'] as $field) {
            $this->assertArrayHasKey($field, $workgroup['user']);
        }
        foreach (['password', 'remember_token'] as $secret) {
            $this->assertArrayNotHasKey($secret, $workgroup['user']);
        }
    }
}
