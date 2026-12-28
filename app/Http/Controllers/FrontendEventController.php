<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Services\EventOccurrences;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class FrontendEventController extends Controller
{
    public function __construct(private EventOccurrences $occurrences) {}

    public function index()
    {
        $locale = app()->getLocale();
        $cacheKey = 'frontend_events_data_'.$locale;

        $cachedData = Cache::remember($cacheKey, 1800, function () {
            $windowStart = now();
            $windowEnd = now()->addYears(1);

            $baseEvents = CalendarEvent::where('start', '<=', $windowEnd)->get();

            // By date only: featured events get a badge, not a place out of order
            $expandedEvents = $this->occurrences->expand($baseEvents, $windowStart, $windowEnd);

            $events = $expandedEvents->groupBy(function ($event) {
                return Carbon::parse($event->start)->translatedFormat('F Y');
            });

            $allEventsJSON = $expandedEvents->map(function ($event) {
                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'start' => $event->start->toIso8601String(),
                    'end' => $event->end->toIso8601String(),
                    'series_start' => $event->getOriginal('start')->toIso8601String(),
                    'series_end' => $event->getOriginal('end')->toIso8601String(),
                    'color' => $event->color ?? '#00698f',
                    'description' => $event->description,
                    'organizer' => $event->organizer,
                    'location' => $event->location,
                    'location_info' => $event->location_link_info,
                    'recurrence' => $event->recurrence ?? ['once'],
                    'formatted_recurrence' => $event->formatted_recurrence,
                    'is_featured' => (bool) $event->is_featured,
                    'is_hero' => (bool) $event->is_hero,
                    'user_id' => $event->user_id,
                ];
            })->toJson();

            return [
                'events' => $events,
                'allEventsJSON' => $allEventsJSON,
            ];
        });

        $organizerCatalog = CalendarEvent::getOrganizerCatalog(auth()->user(), $locale);

        return view('frontend.events', array_merge($cachedData, [
            'organizerGroups' => $organizerCatalog['groups'],
            'defaultOrganizer' => $organizerCatalog['default_organizer'],
        ]));
    }
}
