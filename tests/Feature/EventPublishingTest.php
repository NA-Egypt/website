<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\ServiceCommittee;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EventPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        $this->travelTo(Carbon::parse('2026-12-28 12:00', 'Africa/Cairo'));
    }

    private function userWith(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }

    private function event(User $owner, array $attributes = []): CalendarEvent
    {
        return CalendarEvent::create($attributes + [
            'title' => 'Learning day',
            'start' => '2027-01-08 14:00',
            'end' => '2027-01-08 21:00',
            'recurrence' => ['once'],
            'user_id' => $owner->id,
            'color' => '#00698f',
            'organizer' => 'Committee',
        ]);
    }

    private function previewDates(string $start, string $end, array $recurrence): array
    {
        $query = http_build_query(compact('start', 'end', 'recurrence'));

        return array_map(
            fn (array $date) => substr($date['start'], 0, 16),
            $this->getJson("/web-calendar-events/preview?{$query}")->assertOk()->json('dates')
        );
    }

    public function test_the_preview_shows_the_dates_that_will_be_published(): void
    {
        $this->actingAs($this->userWith('Committees'));

        $this->assertSame(
            ['2027-01-02T20:00', '2027-02-06T20:00', '2027-03-06T20:00'],
            $this->previewDates('2027-01-02T20:00', '2027-01-02T22:00', ['1st'])
        );
        // The 9th is a 2nd Saturday, so "1st Saturday" starts in February
        $this->assertSame('2027-02-06T20:00', $this->previewDates('2027-01-09T20:00', '2027-01-09T22:00', ['1st'])[0]);
        // An old series shows its next dates, a far one its first
        $this->assertSame('2027-01-02T20:00', $this->previewDates('2024-06-01T20:00', '2024-06-01T22:00', ['1st'])[0]);
        $this->assertSame('2028-05-06T20:00', $this->previewDates('2028-05-06T20:00', '2028-05-06T22:00', ['1st'])[0]);
        $this->assertSame(0, CalendarEvent::count());
    }

    public function test_the_preview_is_for_signed_in_people_and_known_patterns(): void
    {
        $url = '/web-calendar-events/preview?start=2027-01-02T20:00&end=2027-01-02T22:00&recurrence[]=';

        $this->getJson($url.'weekly')->assertUnauthorized();
        $this->actingAs($this->userWith('Committees'))->getJson($url.'sometimes')->assertUnprocessable();
    }

    public function test_an_event_can_be_edited_when_its_organizer_left_the_list(): void
    {
        $owner = $this->userWith('Committees');
        $event = $this->event($owner, ['organizer' => 'Old spelling']);

        // The form leaves out an organizer that was not changed
        $this->actingAs($owner)->putJson("/web-calendar-events/{$event->id}", [
            'title' => 'Renamed', 'start' => '2027-01-08T14:00', 'end' => '2027-01-08T21:00',
        ])->assertOk();

        $this->assertSame(['Renamed', 'Old spelling'], [$event->fresh()->title, $event->fresh()->organizer]);
        $this->putJson("/web-calendar-events/{$event->id}", ['organizer' => 'Old spelling'])->assertJsonValidationErrorFor('organizer');
    }

    public function test_a_deleted_event_can_be_brought_back_by_its_owner_only(): void
    {
        $owner = $this->userWith('Committees');
        $event = $this->event($owner);

        $this->actingAs($owner)->deleteJson("/web-calendar-events/{$event->id}")->assertNoContent();
        $this->assertSoftDeleted($event);

        $this->actingAs($this->userWith('Committees'))->postJson("/web-calendar-events/{$event->id}/restore")->assertForbidden();
        $this->actingAs($owner)->postJson("/web-calendar-events/{$event->id}/restore")->assertOk();
        $this->assertNotSoftDeleted($event);
    }

    public function test_only_people_who_may_change_an_event_see_its_menu(): void
    {
        $owner = $this->userWith('Committees');
        ServiceCommittee::create(['ar_name' => 'لجنة', 'en_name' => 'Committee', 'status' => 1, 'user_id' => $owner->id]);
        $this->event($owner, ['title' => "Men's \"day\""]);
        $this->event($this->userWith('Committees'), ['title' => 'Someone else', 'start' => '2027-01-09 14:00', 'end' => '2027-01-09 16:00']);
        $menus = fn () => substr_count($this->get('/events')->assertOk()->getContent(), 'data-event-action="edit"');

        $this->assertSame(0, $menus());
        $this->get('/events')->assertDontSee('data-event-action="', false);
        $this->actingAs($owner);
        $this->assertSame(1, $menus());
        $this->get('/events')->assertSee('data-event-action="create"', false);
        $this->actingAs($this->userWith('rsc'));
        $this->assertSame(2, $menus());
    }
}
