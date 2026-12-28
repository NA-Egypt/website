<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Services\EventCalendarExport;
use App\Services\EventOccurrences;
use App\Support\EventPresenter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FrontendEventController extends Controller
{
    public const VIEWS = ['activities', 'meetings', 'calendar'];

    public function index(Request $request, EventOccurrences $occurrences)
    {
        [$activities, $meetings] = $occurrences->nextOfEach()
            ->partition(fn (CalendarEvent $event) => $event->isActivity());

        $view = $request->query('view');
        $canCreate = Gate::allows('create', CalendarEvent::class);
        $organizers = $canCreate
            ? CalendarEvent::getOrganizerCatalog($request->user(), app()->getLocale())
            : ['groups' => [], 'default_organizer' => ''];

        return view('frontend.events', [
            'view' => in_array($view, self::VIEWS, true) ? $view : 'activities',
            'activities' => $activities->values(),
            'meetings' => $meetings->values(),
            'organizerGroups' => $organizers['groups'],
            'defaultOrganizer' => $organizers['default_organizer'],
        ]);
    }

    public function show(CalendarEvent $calendarEvent, EventOccurrences $occurrences, ?string $date = null)
    {
        $upcoming = $occurrences->upcomingDates($calendarEvent);
        $event = $date ? $this->occurrenceOn($calendarEvent, $date, $occurrences) : ($upcoming->first() ?? $calendarEvent);

        // The event was moved since this link was shared: show where it is now
        if (! $event) {
            return redirect()->route('frontend.events.show', $calendarEvent);
        }

        return view('frontend.event-show', [
            'event' => $event,
            'show' => new EventPresenter($event),
            'otherDates' => $calendarEvent->isRecurring()
                ? $upcoming->filter(fn (CalendarEvent $other) => $other->start->gt($event->start))->take(4)
                : collect(),
        ]);
    }

    public function ics(CalendarEvent $calendarEvent, string $date, EventOccurrences $occurrences, EventCalendarExport $export)
    {
        $event = $this->occurrenceOn($calendarEvent, $date, $occurrences);
        abort_unless((bool) $event, 404);

        return response($export->ics([$event]), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => "inline; filename=\"na-egypt-{$calendarEvent->id}-{$date}.ics\"",
        ]);
    }

    /**
     * The calendar people subscribe to once. Built fresh each time, so a change
     * is there on the next check; unchanged calendars get a short "304" answer.
     */
    public function feed(Request $request, EventOccurrences $occurrences, EventCalendarExport $export)
    {
        $response = response($export->ics($occurrences->activityFeed(), __('messages.events_feed_name')), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="na-egypt-activities.ics"',
        ]);
        $response->setEtag(md5($response->getContent()));
        $response->isNotModified($request);

        return $response;
    }

    private function occurrenceOn(CalendarEvent $event, string $date, EventOccurrences $occurrences): ?CalendarEvent
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year) ? $occurrences->on($event, Carbon::create($year, $month, $day)) : null;
    }
}
