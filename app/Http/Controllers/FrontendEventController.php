<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Services\EventOccurrences;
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
}
