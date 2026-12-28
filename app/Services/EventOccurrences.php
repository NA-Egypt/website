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
     * Each event once, on its current or next date within a year, soonest first.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function nextOfEach(): Collection
    {
        $to = now()->addYear();

        // From the start of today, so a meeting that is on right now is not skipped
        return $this->expand(CalendarEvent::where('start', '<=', $to)->get(), today(), $to)
            ->filter(fn (CalendarEvent $event) => $event->end->isFuture())
            ->unique('id')
            ->values();
    }

    /**
     * The occurrence that starts on this day, if there is one.
     */
    public function on(CalendarEvent $event, CarbonInterface $day): ?CalendarEvent
    {
        return $this->expand([$event], $day->copy()->startOfDay(), $day->copy()->endOfDay())
            ->first(fn (CalendarEvent $occurrence) => $occurrence->start->isSameDay($day));
    }

    /**
     * Dates of this event that have not ended, soonest first, within a year.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function upcomingDates(CalendarEvent $event): Collection
    {
        return $this->expand([$event], today(), now()->addYear())
            ->filter(fn (CalendarEvent $occurrence) => $occurrence->end->isFuture())
            ->values();
    }

    /**
     * The next dates a repeat pattern gives, for an event that is still being written.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function preview(CalendarEvent $draft, int $limit): Collection
    {
        $from = $draft->start->isFuture() ? $draft->start->copy()->startOfDay() : today();

        return $this->expand([$draft], $from, $from->copy()->addYear())
            ->filter(fn (CalendarEvent $occurrence) => $occurrence->end->isFuture())
            ->take($limit)
            ->values();
    }

    /**
     * The next activities (not routine service meetings), soonest first.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function upcomingActivities(int $limit): Collection
    {
        return $this->nextOfEach()
            ->filter(fn (CalendarEvent $event) => $event->isActivity())
            ->take($limit)
            ->values();
    }

    /**
     * Every activity date for people who subscribed: a year ahead, and three
     * months back so an event does not vanish from their calendar once it ends.
     *
     * @return Collection<int, CalendarEvent>
     */
    public function activityFeed(): Collection
    {
        $to = now()->addYear();
        $activities = CalendarEvent::where('start', '<=', $to)->get()
            ->filter(fn (CalendarEvent $event) => $event->isActivity());

        return $this->expand($activities, today()->subMonths(3), $to);
    }
}
