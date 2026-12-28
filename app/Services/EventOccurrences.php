<?php

namespace App\Services;

use App\Models\CalendarEvent;
use App\Traits\EventRecurrenceTrait;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Turns stored events into the dated occurrences people see.
 */
class EventOccurrences
{
    use EventRecurrenceTrait;

    /**
     * Every occurrence in the window, soonest first. Each one is a copy of its
     * event with `start` and `end` set to that date; getOriginal() still gives
     * the dates the series was saved with.
     *
     * @param  iterable<CalendarEvent>  $events
     * @return Collection<int, CalendarEvent>
     */
    public function expand(iterable $events, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $occurrences = collect();

        foreach ($events as $event) {
            foreach ($this->generateOccurrences($event, $from, $to) as $instance) {
                $occurrence = clone $event;
                $occurrence->start = $instance['start'];
                $occurrence->end = $instance['end'];
                $occurrences->push($occurrence);
            }
        }

        return $occurrences->sortBy(fn (CalendarEvent $event) => $event->start->timestamp)->values();
    }

    /**
     * The next activities (not routine service meetings), soonest first.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function upcomingActivities(int $limit): Collection
    {
        $from = now();
        $to = now()->addYear();

        $activities = CalendarEvent::where('start', '<=', $to)->get()
            ->filter(fn (CalendarEvent $event) => $event->isActivity());

        return $this->expand($activities, $from, $to)->unique('id')->take($limit)->values();
    }
}
