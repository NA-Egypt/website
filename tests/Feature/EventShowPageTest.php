<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\EventCalendarExport;
use App\Support\EventPresenter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

class EventShowPageTest extends TestCase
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
        return CalendarEvent::create($attributes + [
            'title' => 'Event',
            'end' => Carbon::parse($attributes['start'])->addHours(2),
            'recurrence' => ['once'],
            'user_id' => User::value('id') ?? User::factory()->create()->id,
            'color' => '#00698f',
            'organizer' => 'Committee',
        ])->fresh();
    }

    private function series(): CalendarEvent
    {
        return $this->event(['title' => 'Translation', 'start' => '2026-10-03 20:00', 'recurrence' => ['1st']]);
    }

    public function test_a_one_time_event_shows_its_details(): void
    {
        $event = $this->event(['title' => 'Learning day', 'start' => '2027-01-08 14:00', 'location' => 'Alexandria', 'description' => 'Bring a friend']);

        $this->get("/events/{$event->id}")->assertOk()
            ->assertSee('Learning day')->assertSee('Alexandria')->assertSee('Bring a friend')->assertSee('Committee')
            ->assertSee('https://wa.me/?text=', false)
            ->assertSee('calendar.google.com', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('content="index, follow"', false);
        $this->get('/events')->assertSee("/events/{$event->id}\"", false);
    }

    public function test_a_series_opens_on_its_next_date_or_the_one_in_the_address(): void
    {
        $series = $this->series();

        $next = $this->get("/events/{$series->id}")->assertOk()->assertSee('content="noindex, follow"', false);
        $this->assertSame('2027-01-02', $next->viewData('event')->start->toDateString());
        $this->assertSame(['2027-02-06', '2027-03-06', '2027-04-03', '2027-05-01'],
            $next->viewData('otherDates')->map(fn ($date) => $date->start->toDateString())->values()->all());

        $march = $this->get("/events/{$series->id}/2027-03-06")->assertOk();
        $this->assertSame('2027-03-06', $march->viewData('event')->start->toDateString());
        $march->assertSee('rel="canonical" href="'.route('frontend.events.show', $series->id).'"', false);
    }

    public function test_a_past_date_says_so_and_points_to_the_next_one(): void
    {
        $series = $this->series();

        $this->get("/events/{$series->id}/2026-12-05")->assertOk()
            ->assertSee(__('messages.events_over'))
            ->assertSee("/events/{$series->id}/2027-01-02", false)
            ->assertDontSee('calendar.google.com', false);

        $over = $this->event(['start' => '2026-12-11 14:00']);
        $this->get("/events/{$over->id}")->assertOk()->assertSee(__('messages.events_over'))->assertSee(__('messages.events_see_all_upcoming'));
    }

    public function test_dates_the_event_is_not_on_lead_to_its_page(): void
    {
        $event = $this->event(['start' => '2027-01-08 14:00']);

        foreach (['2027-01-09', '2027-02-31', '0000-00-00'] as $date) {
            $this->get("/events/{$event->id}/{$date}")->assertRedirect(route('frontend.events.show', $event->id));
            $this->get("/events/{$event->id}/{$date}/calendar.ics")->assertNotFound();
        }
        $this->get('/events/999999')->assertNotFound();
        $this->get('/events/abc')->assertNotFound();

        $event->delete();
        $this->get("/events/{$event->id}")->assertNotFound();
    }

    public function test_event_text_cannot_run_as_markup_and_links_stay_whole(): void
    {
        $event = $this->event([
            'title' => '</script><script>alert(1)</script>',
            'start' => '2027-01-08 14:00',
            'description' => '<img src=x onerror=alert(2)> https://example.org/a?b=1&c=2" onclick="alert(3)',
        ]);

        $this->get("/events/{$event->id}")->assertOk()
            ->assertDontSee('<script>alert(1)', false)
            ->assertDontSee('<img src=x', false)
            ->assertDontSee('" onclick="alert(3)', false)
            ->assertSee('<a href="https://example.org/a?b=1&amp;c=2" target="_blank"', false);
    }

    public function test_calendar_file_keeps_cairo_times_across_summer_time(): void
    {
        $series = $this->event(['title' => 'Phones', 'start' => '2026-12-01 21:00', 'recurrence' => ['1st']]);

        // UTC+2 in winter, UTC+3 in summer: 9 PM in Cairo both times
        $winter = $this->get("/events/{$series->id}/2027-01-05/calendar.ics")->assertOk();
        $this->assertStringStartsWith('text/calendar', $winter->headers->get('Content-Type'));
        $this->assertStringContainsString("DTSTART:20270105T190000Z\r\nDTEND:20270105T210000Z\r\n", $winter->getContent());
        $this->assertStringContainsString("UID:event-{$series->id}-20270105@naegypt.org\r\n", $winter->getContent());
        $this->assertStringContainsString('DTSTART:20270601T180000Z', $this->get("/events/{$series->id}/2027-06-01/calendar.ics")->getContent());
    }

    public function test_calendar_file_escapes_and_folds_text(): void
    {
        $title = 'اليوم التعليمي; الأول, '.str_repeat('زمالة ', 30);
        $event = $this->event(['title' => trim($title), 'start' => '2027-01-08 14:00', 'description' => "One\r\nEND:VEVENT\r\nBEGIN:VEVENT"]);

        $ics = app(EventCalendarExport::class)->ics([$event]);

        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $this->assertSame(1, substr_count($ics, "\r\nEND:VEVENT"));
        $this->assertStringContainsString('SUMMARY:اليوم التعليمي\; الأول\, زمالة', str_replace("\r\n ", '', $ics));
    }

    public function test_a_series_is_shared_with_its_date_and_a_one_time_event_without(): void
    {
        $once = new EventPresenter($this->event(['title' => 'Learning day', 'start' => '2027-01-08 14:00', 'location' => 'Alexandria']));
        $series = new EventPresenter($this->series());

        $this->assertStringEndsWith("/events/{$once->event->id}", $once->url());
        $this->assertStringEndsWith("/events/{$series->event->id}/2026-10-03", $series->url());
        $this->assertStringContainsString('Learning day', $once->shareText());
        $this->assertStringContainsString('Alexandria', rawurldecode($once->whatsappUrl()));
        $this->assertStringContainsString($once->url(), rawurldecode($once->whatsappUrl()));
    }

    public function test_the_homepage_links_to_the_event(): void
    {
        $hero = $this->event(['title' => 'Convention', 'start' => '2027-01-15 10:00', 'is_hero' => true]);

        $this->assertSame(2, substr_count($this->get('/')->assertOk()->getContent(), 'href="'.route('frontend.events.show', $hero->id).'"'));
    }
}
