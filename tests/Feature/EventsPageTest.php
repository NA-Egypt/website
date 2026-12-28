<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\ServiceCommittee;
use App\Models\User;
use App\Services\EventOccurrences;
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

    public function test_event_text_cannot_break_out_of_the_calendar_data(): void
    {
        $title = "Men's day '><script>alert(1)</script>";
        $this->event(['title' => $title, 'start' => '2027-01-08 14:00']);

        $html = $this->get('/events')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertSame(1, preg_match('/data-initial-events="([^"]*)"/', $html, $match));
        $this->assertSame($title, json_decode(html_entity_decode($match[1], ENT_QUOTES), true)[0]['title']);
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
            ->assertSee('data-csrf-token="'.csrf_token().'"', false)
            ->assertSee('var token = "'.csrf_token().'"', false);
    }
}
