<?php

namespace Tests\Feature;

use App\Models\CommitteeReport;
use App\Models\ServiceCommittee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Approved committee reports open to restricted consumers (GSRs, area
 * service bodies, guests) on the 10th of the month after the meeting.
 * The listing queries and the single-report check must agree on this.
 */
class CommitteeReportReleaseTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCommittee $committee;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        foreach (['super admin', 'rsc', 'ServiceBody', 'gsr', 'Committees'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $owner = User::factory()->create();
        $this->committee = $this->committeeFor($owner);
    }

    private function committeeFor(User $user, array $attributes = []): ServiceCommittee
    {
        return ServiceCommittee::create(array_merge([
            'ar_name' => 'لجنة '.$user->id,
            'en_name' => 'Committee '.$user->id,
            'email' => $user->email,
            'user_id' => $user->id,
            'ar_address' => 'العنوان',
            'en_address' => 'Address',
            'location' => 'https://maps.google.com',
            'chairman_name' => 'Name',
            'chairman_phone' => '12345678',
        ], $attributes));
    }

    private function report(string $meetingDate, string $status = 'approved', ?ServiceCommittee $committee = null): CommitteeReport
    {
        return CommitteeReport::create([
            'service_committee_id' => ($committee ?? $this->committee)->id,
            'meeting_date' => $meetingDate,
            'report_date' => $meetingDate,
            'status' => $status,
            'body' => 'Body',
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public static function releaseCases(): array
    {
        return [
            // today, meeting date, released?
            'same month' => ['2026-12-21', '2026-12-03', false],
            'next month before the 10th' => ['2026-12-09', '2026-11-20', false],
            'next month on the 10th' => ['2026-12-10', '2026-11-20', true],
            'meeting on the 31st, Jan 10th' => ['2027-01-10', '2026-12-31', true],
            'meeting on Jan 31st, Feb 10th' => ['2027-02-10', '2027-01-31', true],
            'meeting on Mar 31st, Apr 10th' => ['2027-04-10', '2027-03-31', true],
            'long past' => ['2026-12-21', '2025-06-15', true],
        ];
    }

    #[DataProvider('releaseCases')]
    public function test_release_date_rule(string $today, string $meetingDate, bool $released): void
    {
        $this->travelTo(Carbon::parse($today.' 09:00:00'));
        $report = $this->report($meetingDate);

        $this->assertSame($released, $report->fresh()->isReleased(), 'single-report check');
        $this->assertSame($released, CommitteeReport::released()->whereKey($report->id)->exists(), 'listing query');
        $this->assertSame(! $released, CommitteeReport::notYetReleased()->whereKey($report->id)->exists(), 'archive hide list');
    }

    public function test_listing_and_single_check_agree_for_every_day(): void
    {
        $reports = [];
        for ($d = Carbon::parse('2026-09-01'); $d->lte(Carbon::parse('2027-04-30')); $d->addDay()) {
            $reports[] = $this->report($d->toDateString());
        }

        foreach (['2026-12-01', '2026-12-09', '2026-12-10', '2027-01-31', '2027-03-01', '2027-03-10', '2027-04-30'] as $today) {
            $this->travelTo(Carbon::parse($today.' 12:00:00'));
            $listed = CommitteeReport::released()->pluck('id')->all();

            foreach ($reports as $report) {
                $this->assertSame(
                    $report->fresh()->isReleased(),
                    in_array($report->id, $listed, true),
                    "today {$today}, meeting {$report->meeting_date->toDateString()}"
                );
            }
        }
    }

    public function test_service_body_user_cannot_read_a_submitted_report_through_the_api(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        $submitted = $this->report('2026-12-03', 'submitted');
        $notYet = $this->report('2026-12-03');
        $released = $this->report('2026-11-03');

        $area = $this->userWithRole('ServiceBody');

        $this->actingAs($area, 'sanctum')->getJson("/api/v1/committee-reports/{$submitted->id}")->assertForbidden();
        $this->actingAs($area, 'sanctum')->getJson("/api/v1/committee-reports/{$notYet->id}")->assertForbidden();
        $this->actingAs($area, 'sanctum')->getJson("/api/v1/committee-reports/{$released->id}")->assertOk();

        // Same answers as the web page.
        $this->actingAs($area)->get(route('committee-reports.show', $submitted->id))->assertForbidden();
        $this->actingAs($area)->get(route('committee-reports.show', $notYet->id))->assertForbidden();
        $this->actingAs($area)->get(route('committee-reports.show', $released->id))->assertOk();
    }

    public function test_web_access_rules_by_role(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        $draft = $this->report('2026-12-03', 'draft');
        $submitted = $this->report('2026-12-03', 'submitted');

        $workgroupOwner = User::factory()->create();
        $workgroup = $this->committeeFor($workgroupOwner, ['parent_id' => $this->committee->id]);
        $workgroupDraft = $this->report('2026-12-03', 'draft', $workgroup);

        $owner = User::find($this->committee->user_id);
        $otherCommittee = User::factory()->create();
        $this->committeeFor($otherCommittee);
        $gsr = $this->userWithRole('gsr');
        $rsc = $this->userWithRole('rsc');
        $admin = $this->userWithRole('super admin');

        $cases = [
            [$owner, $draft, 200], [$owner, $workgroupDraft, 200],
            [$workgroupOwner, $draft, 403], [$workgroupOwner, $workgroupDraft, 200],
            [$otherCommittee, $draft, 403], [$otherCommittee, $submitted, 200],
            [$gsr, $submitted, 403],
            [$rsc, $draft, 403], [$rsc, $submitted, 200],
            [$admin, $draft, 200],
        ];

        foreach ($cases as [$user, $report, $status]) {
            $this->actingAs($user)->get(route('committee-reports.show', $report->id))
                ->assertStatus($status);
        }
    }

    public function test_gsr_index_lists_only_released_reports(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        $released = $this->report('2026-11-28');
        $this->report('2026-12-03');
        $this->report('2026-10-03', 'submitted');

        $reports = $this->actingAs($this->userWithRole('gsr'))
            ->get(route('committee-reports.index'))->assertOk()->viewData('reports');

        $this->assertSame([$released->id], $reports->pluck('id')->all());
    }
}
