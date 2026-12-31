<?php

namespace Tests\Feature;

use App\Models\CommitteeReport;
use App\Models\ServiceCommittee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Only RSC and super admins approve reports, and a committee takes in only its own workgroups' reports. */
class CommitteeReportApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $chair;

    private ServiceCommittee $committee;

    private ServiceCommittee $workgroup;

    private ServiceCommittee $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        Storage::fake('local');
        Storage::fake('storagebox');
        Queue::fake();
        Notification::fake();

        $this->chair = $this->person('Committees');
        $this->committee = $this->committee('Mine', $this->chair);
        $this->workgroup = $this->committee('My workgroup', $this->person('Workgroups'), $this->committee);
        $this->other = $this->committee('Other', $this->person('Committees'));
    }

    private function person(string $role): User
    {
        return User::factory()->create()->assignRole(Role::findOrCreate($role, 'web'));
    }

    private function committee(string $name, User $user, ?ServiceCommittee $parent = null): ServiceCommittee
    {
        return ServiceCommittee::create([
            'ar_name' => $name, 'en_name' => $name, 'email' => $user->email, 'user_id' => $user->id, 'parent_id' => $parent?->id,
            'chairman_name' => 'x', 'chairman_phone' => '1', 'ar_address' => 'x', 'en_address' => 'x', 'location' => 'x', 'status' => 'active',
        ]);
    }

    private function report(ServiceCommittee $committee, string $status = 'draft', ?CommitteeReport $inside = null): CommitteeReport
    {
        return CommitteeReport::create([
            'service_committee_id' => $committee->id, 'meeting_date' => '2026-06-10', 'report_date' => '2026-06-10', 'meeting_day_description' => 'x',
            'body' => '[]', 'status' => $status, 'parent_report_id' => $inside?->id,
        ]);
    }

    /**
     * @param  array<mixed>  $more
     * @return array<string, mixed>
     */
    private function form(string $status, array $more = []): array
    {
        return $more + [
            'service_committee_id' => $this->committee->id, 'meeting_date' => '2026-06-10', 'meeting_day_description' => 'Saved',
            'sections' => [['headline' => 'x', 'content' => 'x']], 'status' => $status,
        ];
    }

    public function test_a_committee_cannot_approve_its_own_report(): void
    {
        $report = $this->report($this->committee);

        $this->actingAs($this->chair)->post(route('committee-reports.store'), $this->form('approved'))->assertSessionHasErrors('status');
        $this->put(route('committee-reports.update', $report), $this->form('approved'))->assertSessionHasErrors('status');

        Sanctum::actingAs($this->chair);
        foreach (['approved', 'returned', 'embedded'] as $status) {
            $this->postJson('/api/v1/committee-reports', ['service_committee_id' => $this->committee->id, 'status' => $status])->assertJsonValidationErrors('status');
            $this->putJson("/api/v1/committee-reports/{$report->id}", ['status' => $status])->assertJsonValidationErrors('status');
        }

        $this->assertSame(1, CommitteeReport::count());
        $this->assertSame('draft', $report->fresh()->status);
    }

    public function test_a_committee_still_saves_and_submits_its_report(): void
    {
        foreach (['draft', 'submitted'] as $status) {
            $report = $this->report($this->committee);
            $this->actingAs($this->chair)->post(route('committee-reports.store'), $this->form($status))->assertSessionHasNoErrors();
            $this->put(route('committee-reports.update', $report), $this->form($status))->assertSessionHasNoErrors();
            $this->assertSame(2, CommitteeReport::where(['status' => $status, 'meeting_day_description' => 'Saved'])->count());
        }

        Sanctum::actingAs($this->chair);
        $this->postJson('/api/v1/committee-reports', [
            'service_committee_id' => $this->committee->id, 'status' => 'submitted', 'meeting_date' => '2026-06-10', 'report_date' => '2026-06-10', 'meeting_day_description' => 'x', 'body' => '[]',
        ])->assertCreated();
        $this->putJson('/api/v1/committee-reports/'.$this->report($this->committee)->id, ['status' => 'submitted', 'parent_report_id' => null])->assertOk();
    }

    /** @return array<string, array{string}> */
    public static function approvers(): array
    {
        return ['RSC' => ['rsc'], 'super admin' => ['super admin']];
    }

    #[DataProvider('approvers')]
    public function test_rsc_and_super_admins_still_save_approved_reports(string $role): void
    {
        $approver = $this->person($role);
        $approved = $this->report($this->committee, 'approved');

        $this->actingAs($approver)->post(route('committee-reports.store'), $this->form('approved'))->assertSessionHasNoErrors();
        $this->put(route('committee-reports.update', $approved), $this->form('approved'))->assertSessionHasNoErrors();
        $this->assertSame(2, CommitteeReport::where(['status' => 'approved', 'meeting_day_description' => 'Saved'])->count());

        Sanctum::actingAs($approver);
        $this->putJson("/api/v1/committee-reports/{$approved->id}", ['status' => 'returned'])->assertOk();
    }

    public function test_a_committee_takes_in_only_its_own_workgroups_drafts(): void
    {
        $mine = $this->report($this->workgroup);
        $refused = [
            'another committee' => $this->report($this->other, 'submitted'),
            "another committee's workgroup" => $this->report($this->committee('Their workgroup', $this->person('Workgroups'), $this->other)),
            'its own report' => $this->report($this->committee),
            'already in another report' => $this->report($this->workgroup, 'embedded', $this->report($this->committee, 'submitted')),
        ];
        $before = array_map(fn (CommitteeReport $report) => $report->fresh()->only(['status', 'parent_report_id']), $refused);
        $ids = [$mine->id, ...array_values(array_map(fn (CommitteeReport $report) => $report->id, $refused))];

        // Saved with what is allowed; the rest is left as it was.
        $this->actingAs($this->chair)->post(route('committee-reports.store'), $this->form('draft', ['embedded_workgroup_report_ids' => $ids]))->assertSessionHasNoErrors();
        $created = CommitteeReport::where('meeting_day_description', 'Saved')->sole();
        $this->assertSame([$mine->id], $created->embeddedWorkgroupReports()->pluck('id')->all());

        $this->put(route('committee-reports.update', $created), $this->form('draft', ['embedded_workgroup_report_ids' => $ids]))->assertSessionHasNoErrors();
        $this->assertSame([$mine->id], $created->embeddedWorkgroupReports()->pluck('id')->all());
        $this->assertSame('embedded', $mine->fresh()->status);
        $this->assertSame($before, array_map(fn (CommitteeReport $report) => $report->fresh()->only(['status', 'parent_report_id']), $refused));

        // Taking it out again gives the workgroup its draft back.
        $this->put(route('committee-reports.update', $created), $this->form('draft'))->assertSessionHasNoErrors();
        $this->assertSame(['status' => 'draft', 'parent_report_id' => null], $mine->fresh()->only(['status', 'parent_report_id']));
    }

    public function test_through_the_app_a_workgroup_joins_only_its_own_committees_draft(): void
    {
        $report = $this->report($this->workgroup);
        Sanctum::actingAs($this->workgroup->user);

        foreach ([$this->report($this->other), $this->report($this->committee, 'approved')] as $notAllowed) {
            $this->putJson("/api/v1/committee-reports/{$report->id}", ['parent_report_id' => $notAllowed->id])->assertJsonValidationErrors('parent_report_id');
        }
        $draft = $this->report($this->committee);
        $this->putJson("/api/v1/committee-reports/{$report->id}", ['parent_report_id' => $draft->id])->assertOk();
        $this->assertSame($draft->id, $report->fresh()->parent_report_id);

        // A committee has no parent, so nothing to join.
        Sanctum::actingAs($this->chair);
        $this->putJson("/api/v1/committee-reports/{$draft->id}", ['parent_report_id' => $this->report($this->other)->id])->assertJsonValidationErrors('parent_report_id');
    }
}
