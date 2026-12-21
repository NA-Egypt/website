<?php

namespace Tests\Feature;

use App\Models\Day;
use App\Models\ServiceBody;
use App\Models\ServiceBodyAgenda;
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
 * An approved agenda opens to restricted consumers (GSRs, guests) on the
 * coming 10th: the 10th of the meeting's month if the meeting is on or
 * before the 10th, otherwise the 10th of the following month.
 *
 * The listing query and the single-agenda check must agree on this.
 */
class ServiceBodyAgendaReleaseTest extends TestCase
{
    use RefreshDatabase;

    private ServiceBody $serviceBody;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('storagebox');

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        foreach (['super admin', 'rsc', 'ServiceBody', 'gsr'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $day = Day::first() ?? Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday']);
        $this->serviceBody = ServiceBody::create([
            'ar_name' => 'منطقة تجريبية',
            'en_name' => 'Test Service Body',
            'description' => 'Desc',
            'type' => 'rsc',
            'day_id' => $day->id,
            'date' => '2026-06-01',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'location' => 'Cairo',
        ]);
    }

    private function agenda(string $meetingDate, string $status = 'approved', bool $exceptional = false): ServiceBodyAgenda
    {
        return ServiceBodyAgenda::create([
            'service_body_id' => $this->serviceBody->id,
            'agenda_date' => $meetingDate,
            'meeting_date' => $meetingDate,
            'status' => $status,
            'is_exceptional' => $exceptional,
            'body' => [],
            'groups_joined' => [],
        ]);
    }

    public static function releaseCases(): array
    {
        return [
            // today, meeting date, released?
            'early meeting, before its 10th' => ['2026-12-05', '2026-12-01', false],
            'early meeting, on its 10th' => ['2026-12-10', '2026-12-01', true],
            'meeting on the 10th itself' => ['2026-12-10', '2026-12-10', true],
            'late meeting, same month' => ['2026-12-21', '2026-12-15', false],
            'late meeting, before next 10th' => ['2026-12-05', '2026-11-15', false],
            'late meeting, after next 10th' => ['2026-12-21', '2026-11-15', true],
            'late December, early January' => ['2027-01-05', '2026-12-15', false],
            'late December, after Jan 10th' => ['2027-01-10', '2026-12-15', true],
            'long past' => ['2026-12-21', '2025-03-20', true],
            'future meeting' => ['2026-12-21', '2027-01-03', false],
        ];
    }

    #[DataProvider('releaseCases')]
    public function test_release_date_rule(string $today, string $meetingDate, bool $released): void
    {
        $this->travelTo(Carbon::parse($today.' 09:00:00'));
        $agenda = $this->agenda($meetingDate);

        $this->assertSame($released, $agenda->fresh()->isReleased(), 'single-agenda check');
        $this->assertSame($released, ServiceBodyAgenda::released()->whereKey($agenda->id)->exists(), 'listing query');
    }

    public function test_listing_and_single_check_agree_for_every_day(): void
    {
        $agendas = [];
        for ($d = Carbon::parse('2026-09-01'); $d->lte(Carbon::parse('2027-02-28')); $d->addDay()) {
            $agendas[] = $this->agenda($d->toDateString());
        }

        foreach (['2026-12-01', '2026-12-09', '2026-12-10', '2026-12-21', '2027-01-05', '2027-01-31'] as $today) {
            $this->travelTo(Carbon::parse($today.' 12:00:00'));
            $listed = ServiceBodyAgenda::released()->pluck('id')->all();

            foreach ($agendas as $agenda) {
                $this->assertSame(
                    $agenda->fresh()->isReleased(),
                    in_array($agenda->id, $listed, true),
                    "today {$today}, meeting {$agenda->meeting_date->toDateString()}"
                );
            }
        }
    }

    public function test_drafts_and_exceptional_agendas(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21'));

        $draft = $this->agenda('2025-01-01', 'draft');
        $exceptional = $this->agenda('2026-12-20', 'approved', true);
        $exceptionalDraft = $this->agenda('2026-12-20', 'submitted', true);

        $this->assertFalse($draft->isReleased());
        $this->assertTrue($exceptional->isReleased());
        $this->assertFalse($exceptionalDraft->isReleased());
        $this->assertEqualsCanonicalizing(
            [$exceptional->id],
            ServiceBodyAgenda::released()->pluck('id')->all()
        );
    }

    public function test_gsr_cannot_open_a_draft_agenda_of_their_service_body(): void
    {
        $draft = $this->agenda('2026-12-15', 'draft');

        $gsr = User::factory()->create(['service_body_id' => $this->serviceBody->id]);
        $gsr->assignRole('gsr');

        $this->actingAs($gsr)->get(route('service-body-agendas.show', $draft->id))->assertForbidden();
        $this->actingAs($gsr)->get(route('service-body-agendas.pdf', $draft->id))->assertForbidden();
    }

    public function test_service_body_member_can_open_their_own_draft_agenda(): void
    {
        $draft = $this->agenda('2026-12-15', 'draft');

        $member = User::factory()->create(['service_body_id' => $this->serviceBody->id]);
        $member->assignRole('ServiceBody');

        $this->actingAs($member)->get(route('service-body-agendas.show', $draft->id))->assertOk();
    }

    public function test_web_index_lists_what_gsrs_can_open(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        $released = $this->agenda('2026-11-15');   // opened Dec 10
        $notYet = $this->agenda('2026-12-15');     // opens Jan 10

        $gsr = User::factory()->create(['service_body_id' => $this->serviceBody->id]);
        $gsr->assignRole('gsr');

        $agendas = $this->actingAs($gsr)->get(route('service-body-agendas.index'))
            ->assertOk()->viewData('agendas');

        $this->assertSame([$released->id], $agendas->pluck('id')->all());
        $this->actingAs($gsr)->get(route('service-body-agendas.show', $released->id))->assertOk();
        $this->actingAs($gsr)->get(route('service-body-agendas.show', $notYet->id))->assertForbidden();
    }

    public function test_api_lists_what_guests_can_open(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        $released = $this->agenda('2026-11-15');
        $this->agenda('2026-12-15');
        $this->agenda('2026-12-05', 'draft');

        $ids = collect($this->getJson('/api/v1/service-body-agendas')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$released->id], $ids);
    }
}
