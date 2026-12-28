<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

class EventFeedTest extends TestCase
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

    private function feed(): string
    {
        $response = $this->get('/events/feed.ics')->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');

        return str_replace("\r\n ", '', $response->getContent());
    }

    public function test_it_holds_activities_and_leaves_out_service_meetings(): void
    {
        $this->event(['title' => 'Learning day', 'start' => '2027-01-08 14:00']);
        $this->event(['title' => 'Workshop', 'start' => '2026-10-03 20:00', 'recurrence' => ['1st'], 'is_featured' => true]);
        $this->event(['title' => 'Committee meeting', 'start' => '2026-10-04 20:00', 'recurrence' => ['1st']]);
        $this->event(['title' => 'Last month', 'start' => '2026-11-20 14:00']);
        $this->event(['title' => 'Long ago', 'start' => '2026-06-01 14:00']);

        $feed = $this->feed();

        $this->assertStringContainsString('SUMMARY:Learning day', $feed);
        $this->assertStringContainsString('SUMMARY:Last month', $feed);
        $this->assertGreaterThanOrEqual(12, substr_count($feed, 'SUMMARY:Workshop'));
        $this->assertStringNotContainsString('Committee meeting', $feed);
        $this->assertStringNotContainsString('Long ago', $feed);
        preg_match_all('/^UID:(.+)$/m', $feed, $uids);
        $this->assertSame($uids[1], array_values(array_unique($uids[1])));
    }

    public function test_it_keeps_egypt_time_in_winter_and_summer(): void
    {
        $this->event(['title' => 'Winter', 'start' => '2027-01-08 14:00']);
        $this->event(['title' => 'Summer', 'start' => '2027-07-30 14:00']);

        $feed = $this->feed();

        $this->assertStringContainsString('DTSTART:20270108T120000Z', $feed);
        $this->assertStringContainsString('DTSTART:20270730T110000Z', $feed);
    }

    public function test_a_change_shows_at_once_and_an_unchanged_feed_is_not_sent_again(): void
    {
        $event = $this->event(['title' => 'Learning day', 'start' => '2027-01-08 14:00']);
        $etag = $this->get('/events/feed.ics')->assertOk()->headers->get('ETag');

        $this->get('/events/feed.ics', ['If-None-Match' => $etag])->assertStatus(304);

        $event->update(['start' => '2027-01-09 14:00', 'end' => '2027-01-09 16:00']);
        $feed = $this->get('/events/feed.ics', ['If-None-Match' => $etag])->assertOk()->getContent();
        $this->assertStringContainsString("UID:event-{$event->id}@naegypt.org", $feed);
        $this->assertStringContainsString('DTSTART:20270109T120000Z', $feed);

        $event->delete();
        $this->assertStringNotContainsString('Learning day', $this->feed());
    }

    public function test_following_is_offered_for_activities_only(): void
    {
        $this->get('/events')->assertOk()->assertSee('id="followOpen"', false)->assertSee('webcal://', false);

        $activity = $this->event(['title' => 'Learning day', 'start' => '2027-01-08 14:00']);
        $meeting = $this->event(['title' => 'Committee meeting', 'start' => '2026-10-04 20:00', 'recurrence' => ['1st']]);

        $this->assertSame(1, substr_count($this->get('/events')->getContent(), 'id="followDialog"'));
        $this->get("/events/{$activity->id}")->assertSee('id="followOpen"', false);
        $this->get("/events/{$meeting->id}")->assertDontSee('id="followOpen"', false);
    }
}
