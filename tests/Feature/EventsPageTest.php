<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\ServiceCommittee;
use App\Models\User;
use App\Services\EventOccurrences;
use App\Support\EventPresenter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EventsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        $this->travelTo(Carbon::parse('2026-12-28 12:00', 'Africa/Cairo'));
    }

    private function event(array $attributes): CalendarEvent
    {
        $start = Carbon::parse($attributes['start']);

        return CalendarEvent::create($attributes + [
            'title' => 'Event',
            'end' => $start->copy()->addHours(2),
            'recurrence' => ['once'],
            'user_id' => User::value('id') ?? User::factory()->create()->id,
            'color' => '#00698f',
            'organizer' => 'Committee',
        ]);
    }

    public function test_events_are_listed_by_date_even_when_a_later_one_is_featured(): void
    {
        $this->event(['title' => 'Featured July', 'start' => '2027-07-30 14:00', 'is_featured' => true]);
        $this->event(['title' => 'Plain tomorrow', 'start' => '2026-12-29 21:00']);

        $this->get('/events')->assertOk()->assertSeeInOrder(['Plain tomorrow', 'Featured July']);
    }

    public function test_event_text_cannot_run_as_markup(): void
    {
        $this->event(['title' => "Men's day '\"><script>alert(1)</script>", 'start' => '2027-01-08 14:00', 'location' => '"><script>alert(1)</script>']);

        $this->get('/events')->assertOk()
            ->assertSee("Men's day")
            ->assertDontSee('<script>alert(1)', false);
    }

    public function test_later_dates_carry_the_series_start_and_saving_it_back_keeps_the_series(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']));
        ServiceCommittee::create(['ar_name' => 'لجنة', 'en_name' => 'Committee', 'status' => 1, 'user_id' => $user->id]);
        $event = $this->event(['title' => 'Monthly', 'start' => '2026-10-03 20:00', 'recurrence' => ['1st']]);

        $march = $this->getJson('/web-calendar-events?start=2027-03-01&end=2027-03-31')->assertOk()->json('data.0');
        $this->assertStringStartsWith('2027-03-06T20:00', $march['start']);
        $this->assertStringStartsWith('2026-10-03T20:00', $march['series_start']);
        $this->assertSame(__('messages.events_repeat_weeks', ['weeks' => __('messages.events_week_1st'), 'weekday' => 'سبت']), $march['repeat_label']);
        $this->assertStringStartsWith('2026-10-03T22:00', $march['series_end']);

        // What the edit forms send when only the title changes
        $this->actingAs($user)->putJson("/web-calendar-events/{$event->id}", [
            'title' => 'Renamed',
            'start' => substr($march['series_start'], 0, 16),
            'end' => substr($march['series_end'], 0, 16),
            'organizer' => 'Committee',
        ])->assertOk();

        $event->refresh();
        $this->assertSame('Renamed', $event->title);
        $this->assertSame('2026-10-03 20:00', $event->start->format('Y-m-d H:i'));
        $this->assertSame(['1st'], $event->recurrence);
    }

    public function test_a_series_older_than_two_years_still_appears(): void
    {
        foreach (['weekly', 'monthly', '1st'] as $pattern) {
            $this->event(['title' => "Old {$pattern}", 'start' => '2023-01-07 20:00', 'recurrence' => [$pattern]]);
        }

        $this->get('/events')->assertOk()->assertSee('Old weekly')->assertSee('Old monthly')->assertSee('Old 1st');
    }

    public function test_a_huge_requested_window_is_capped(): void
    {
        $this->event(['start' => '2026-12-28 20:00', 'recurrence' => ['weekly']]);

        $count = count($this->getJson('/web-calendar-events?start=2026-12-28&end=9999-01-01')->assertOk()->json('data'));

        $this->assertLessThanOrEqual(210, $count);
        $this->assertGreaterThan(200, $count);
    }

    public function test_homepage_picks_the_soonest_activities_and_skips_service_meetings(): void
    {
        $this->event(['title' => 'Past', 'start' => '2026-12-11 14:00']);
        $this->event(['title' => 'July', 'start' => '2027-07-30 14:00']);
        $this->event(['title' => 'April', 'start' => '2027-04-23 14:00']);
        $this->event(['title' => 'January', 'start' => '2027-01-08 14:00']);
        $this->event(['title' => 'Committee', 'start' => '2026-12-05 20:00', 'recurrence' => ['1st']]);
        $this->event(['title' => 'Featured series', 'start' => '2026-12-05 20:00', 'recurrence' => ['1st'], 'is_featured' => true]);

        $titles = app(EventOccurrences::class)->upcomingActivities(3)->pluck('title')->all();

        $this->assertSame(['Featured series', 'January', 'April'], $titles);
    }

    public function test_homepage_banner_goes_once_the_event_is_over(): void
    {
        $this->event(['title' => 'Big day', 'start' => '2026-12-28 10:00', 'end' => '2026-12-28 14:00', 'is_hero' => true]);

        $this->get('/')->assertOk()->assertSee('id="homepage-hero-event-banner"', false);

        $this->travelTo(Carbon::parse('2026-12-28 14:01', 'Africa/Cairo'));
        $this->get('/')->assertOk()->assertDontSee('id="homepage-hero-event-banner"', false);
    }

    public function test_people_who_can_add_events_get_the_token_their_forms_need(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']));
        $this->event(['start' => '2027-01-08 14:00']);

        $this->get('/events')->assertOk()->assertDontSee('data-csrf-token', false);
        $this->actingAs($user)->get('/events')->assertOk()
            ->assertSee('data-csrf-token="'.csrf_token().'"', false);
    }

    public function test_each_event_is_listed_once_under_its_own_section(): void
    {
        $this->event(['title' => 'Learning day', 'start' => '2027-01-08 14:00']);
        $this->event(['title' => 'Translation', 'start' => '2026-10-03 20:00', 'recurrence' => ['1st']]);
        $this->event(['title' => 'Featured series', 'start' => '2026-10-03 20:00', 'recurrence' => ['weekly'], 'is_featured' => true]);
        $this->event(['title' => 'Over', 'start' => '2026-12-27 20:00']);

        $response = $this->get('/events')->assertOk();

        $this->assertSame(['Featured series', 'Learning day'], $response->viewData('activities')->pluck('title')->all());
        $this->assertSame(['Translation'], $response->viewData('meetings')->pluck('title')->all());
        $this->assertSame('2027-01-02', $response->viewData('meetings')->first()->start->toDateString());
        $this->assertSame(3, substr_count($response->getContent(), '<article'));
    }

    public function test_a_meeting_that_is_on_now_stays_until_it_ends(): void
    {
        $this->event(['title' => 'Weekly', 'start' => '2026-12-07 11:00', 'end' => '2026-12-07 13:00', 'recurrence' => ['weekly']]);

        $response = $this->get('/events?view=meetings')->assertOk()->assertSee(__('messages.events_now'));
        $this->assertSame('2026-12-28', $response->viewData('meetings')->first()->start->toDateString());

        $this->travelTo(Carbon::parse('2026-12-28 13:01', 'Africa/Cairo'));
        $this->assertSame('2027-01-04', $this->get('/events')->viewData('meetings')->first()->start->toDateString());
    }

    public function test_the_section_comes_from_the_address(): void
    {
        $this->assertSame('activities', $this->get('/events')->viewData('view'));
        $this->assertSame('meetings', $this->get('/events?view=meetings')->viewData('view'));
        $this->assertSame('calendar', $this->get('/events?view=calendar')->viewData('view'));
        $this->assertSame('activities', $this->get('/events?view=nonsense')->viewData('view'));
        $this->get('/events?view[]=x')->assertOk();
    }

    public function test_empty_sections_say_so(): void
    {
        $this->get('/events')->assertOk()
            ->assertSee(__('messages.events_no_activities'))
            ->assertSee(__('messages.events_no_meetings'))
            ->assertSee('data-vue-app="EventsCalendar"', false);
    }

    public function test_repeat_patterns_read_naturally_in_both_languages(): void
    {
        // 2 January 2027 is a Saturday
        $label = fn (array $recurrence) => $this->event(['start' => '2027-01-02 20:00', 'recurrence' => $recurrence])->repeat_label;

        app()->setLocale('en');
        $this->assertSame('', $label(['once']));
        $this->assertSame('Every Saturday', $label(['weekly']));
        $this->assertSame('Day 2 of every month', $label(['monthly']));
        $this->assertSame('1st and 3rd Saturday of every month', $label(['3rd', '1st']));

        app()->setLocale('ar');
        $this->assertSame('كل سبت', $label(['weekly']));
        $this->assertSame('أول سبت من كل شهر', $label(['1st']));
        $this->assertSame('أول وثالث سبت من كل شهر', $label(['1st', '3rd']));
        $this->assertSame('آخر سبت من كل شهر', $label(['last']));
        $this->assertSame('كل شهرين', $label(['every_two_months']));
    }

    public function test_only_real_places_offer_a_map(): void
    {
        $offersMap = function (?string $location): bool {
            $event = $this->event(['start' => '2027-01-08 14:00', 'location' => $location]);

            return str_contains($this->blade('<x-frontend.event-card :event="$event" />', ['event' => $event]), 'google.com/maps/search');
        };

        $this->assertTrue($offersMap('شارع 9 - المقطم'));
        $this->assertFalse($offersMap('أونلاين عبر زووم'));
        $this->assertFalse($offersMap('Online (Zoom)'));
        $this->assertFalse($offersMap('https://us06web.zoom.us/j/1'));
        $this->assertFalse($offersMap(null));
    }

    public function test_each_kind_of_event_has_its_own_colour_and_its_page_names_the_kind(): void
    {
        $events = [
            'activities' => $this->event(['title' => 'Day out', 'start' => '2027-01-08 14:00', 'location' => 'Cairo']),
            'meetings' => $this->event(['title' => 'Monthly', 'start' => '2027-01-02 20:00', 'location' => 'Cairo', 'recurrence' => ['1st']]),
            'online' => $this->event(['title' => 'On Zoom', 'start' => '2027-01-03 20:00', 'location' => 'https://us02web.zoom.us/j/123', 'recurrence' => ['1st']]),
        ];

        foreach ($events as $kind => $event) {
            $this->get('/events')->assertOk()->assertSee('class="ev-card is-'.$kind, false);
            $this->get((new EventPresenter($event))->url())->assertOk()
                ->assertSee('class="ev-sheet is-'.$kind, false)
                ->assertSee('<span class="ev-kind">'.__("messages.events_kind_{$kind}").'</span>', false);
        }
    }

    public function test_only_the_admin_calendar_has_the_list_view(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']));

        $this->get('/events')->assertOk()->assertDontSee('data-with-list', false);
        $this->actingAs($user)->get('/calendar')->assertOk()->assertSee('data-with-list', false);
    }
}
