<?php

namespace Tests\Feature;

use App\Livewire\MeetingFilter;
use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\Topic;
use App\Support\MeetingStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MeetingCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        // The 4th and last Monday of the month, 19:20 in Cairo.
        $this->travelTo(Carbon::parse('2026-12-28 19:20', config('app.timezone')));

        $city = City::forceCreate(['id' => 1, 'en_name' => 'Cairo', 'ar_name' => 'القاهرة']);
        Neighborhood::forceCreate(['id' => 1, 'en_name' => 'Nasr City', 'ar_name' => 'مدينة نصر', 'city_id' => $city->id]);
        ServiceBody::forceCreate([
            'id' => 1, 'en_name' => 'Cairo Area', 'ar_name' => 'منطقة القاهرة', 'day_id' => 1,
            'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'Cairo',
        ]);
        Topic::forceCreate(['id' => 1, 'en_name' => 'Discussion', 'ar_name' => 'مناقشة']);
    }

    private function group(int $id, array $with = []): Group
    {
        return Group::forceCreate($with + [
            'id' => $id, 'en_name' => "Group $id", 'ar_name' => "مجموعة $id", 'group_type' => 'فعلي',
            'ar_gsr_name' => 'x', 'en_gsr_name' => 'x', 'phone' => '1', 'location' => 'https://maps.google.com/x',
            'service_body_id' => 1, 'neighborhood_id' => 1, 'user_id' => 1, 'ar_address' => 'عنوان', 'en_address' => 'Address',
        ]);
    }

    private function meeting(int $id, string $start, string $end, array $with = []): Meeting
    {
        $groupId = $with['group_id'] ?? $this->group($id)->id;

        return Meeting::forceCreate($with + [
            'id' => $id, 'group_id' => $groupId, 'day_id' => Day::where('en_name', 'Monday')->value('id'), 'topic_id' => 1,
            'start_time' => $start, 'end_time' => $end, 'type' => 'closed', 'lang' => 'arabic', 'status' => 'available',
        ]);
    }

    public static function times(): array
    {
        return [
            'over' => ['17:00', '19:20', 'ended', 'Ended'],
            'on' => ['19:20', '20:00', 'now', 'Happening now'],
            'soon' => ['20:00', '21:00', 'soon', 'Starts in 40 min'],
            'later' => ['21:00', '22:00', 'later', ''],
            'past midnight' => ['19:00', '00:30', 'now', 'Happening now'],
        ];
    }

    #[DataProvider('times')]
    public function test_status_follows_the_clock(string $start, string $end, string $state, string $label): void
    {
        $status = MeetingStatus::of($this->meeting(1, $start, $end), now());

        $this->assertSame([$state, $label], [$status->state, $status->label()]);
    }

    public function test_status_only_shows_for_meetings_that_are_on_this_week(): void
    {
        $monthly = fn (array $weeks) => MeetingStatus::of(new Meeting([
            'start_time' => '19:00', 'end_time' => '20:00', 'status' => 'available', 'recurrence' => $weeks,
        ]), now())?->state;

        $this->assertSame('now', $monthly(['weekly']));
        $this->assertSame('now', $monthly(['4th']));
        $this->assertSame('now', $monthly(['last']));
        $this->assertNull($monthly(['1st', '3rd']));
        $this->assertNull(MeetingStatus::of($this->meeting(1, '19:00', '20:00', ['status' => 'suspended']), now()));
    }

    public function test_no_status_when_this_week_has_a_different_time(): void
    {
        $weekly = $this->meeting(1, '19:00', '20:00');
        $weekly->setRelation('recurring_variations', collect([$this->meeting(2, '21:00', '22:00', ['recurrence' => ['last']])]));
        $this->assertNull(MeetingStatus::of($weekly, now()));

        $weekly->setRelation('recurring_variations', collect([$this->meeting(3, '21:00', '22:00', ['recurrence' => ['1st']])]));
        $this->assertSame('now', MeetingStatus::of($weekly, now())->state);
    }

    public function test_meetings_that_are_over_move_to_the_end(): void
    {
        $this->meeting(1, '10:00', '11:00');
        $this->meeting(2, '21:00', '22:00');
        $this->meeting(3, '19:00', '20:00');

        Livewire::test(MeetingFilter::class)->assertSeeInOrder(['meeting-card-3', 'meeting-card-2', 'meeting-card-1'], false);
        // Another day has no "ended" yet, so it stays in time order.
        $this->travelTo(now()->addDay());
        Livewire::withQueryParams(['day' => 'Monday'])->test(MeetingFilter::class)
            ->assertSeeInOrder(['meeting-card-1', 'meeting-card-3', 'meeting-card-2'], false)
            ->assertDontSeeHtml('data-start=');
    }

    public function test_the_main_button_matches_the_link(): void
    {
        $cases = [
            ['https://maps.app.goo.gl/x', 'href="https://maps.app.goo.gl/x"', 'Directions', 'Join online'],
            ['maps.app.goo.gl/x', 'href="https://maps.app.goo.gl/x"', 'Directions', 'Join online'],
            ['https://zoom.us/j/1', 'href="https://zoom.us/j/1"', 'Join online', 'Directions'],
        ];
        $meeting = $this->meeting(1, '21:00', '22:00');

        foreach ($cases as [$location, $href, $shown, $hidden]) {
            Group::whereKey(1)->update(['location' => $location]);
            Livewire::test(MeetingFilter::class)->assertSeeHtml($href)->assertSee($shown)->assertDontSee($hidden);
        }

        foreach (['', 'javascript:alert(1.5)', 'next to the church'] as $notALink) {
            Group::whereKey(1)->update(['location' => $notALink]);
            Livewire::test(MeetingFilter::class)->assertSee('Group 1')->assertDontSeeHtml('class="mcard-main"');
        }

        $meeting->update(['status' => 'suspended']);
        Group::whereKey(1)->update(['location' => 'https://maps.app.goo.gl/x']);
        Livewire::test(MeetingFilter::class)
            ->assertSee(__('messages.meeting_suspended_notice'))
            ->assertDontSeeHtml('class="mcard-main"');
    }

    public function test_a_meeting_held_only_some_weeks_says_so(): void
    {
        $group = $this->group(9);
        $this->meeting(1, '20:00', '21:00', ['group_id' => $group->id, 'recurrence' => ['1st', '3rd']]);
        $this->meeting(2, '20:00', '21:00', ['group_id' => $group->id, 'recurrence' => ['2nd']]);

        Livewire::test(MeetingFilter::class)->assertSee('1st Week')->assertSee('2nd Week');
    }

    public function test_all_days_loads_whole_days_on_request(): void
    {
        $group = $this->group(50);
        $id = 0;
        foreach (Day::all() as $day) {
            foreach (range(10, 17) as $hour) {
                $this->meeting(++$id, "$hour:00", "$hour:45", ['group_id' => $group->id, 'day_id' => $day->id]);
            }
        }
        $shown = fn ($page) => substr_count($page->html(), 'wire:key="meeting-card-');

        $page = Livewire::withQueryParams(['day' => 'all'])->test(MeetingFilter::class)
            ->assertSee('56 meetings')
            ->assertSee('Show Wednesday (8)');
        $this->assertSame(16, $shown($page));

        $this->assertSame(24, $shown($page->call('showNextDay')->assertSee('Show Thursday (8)')));
        $this->assertSame(16, $shown($page->set('type', 'closed')));

        foreach (range(1, 5) as $ignored) {
            $page->call('showNextDay');
        }
        $this->assertSame(56, $shown($page));
        $page->assertDontSeeHtml('class="ms-next-day"');
    }
}
