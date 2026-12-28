<?php

namespace App\Support;

use App\Models\CalendarEvent;

/**
 * How one dated occurrence reads on a card, on its own page and when shared.
 */
class EventPresenter
{
    /** @var array{type: string, is_link: bool, url: ?string, label: string} */
    public readonly array $place;

    public readonly bool $isOnline;

    public function __construct(public readonly CalendarEvent $event)
    {
        $this->place = $event->location_link_info;

        // Some people type "online on Zoom" instead of the link: still online, and not a place on a map
        $this->isOnline = $this->place['type'] === 'zoom'
            || ($this->place['type'] === 'text' && preg_match('/zoom|online|زو+م|[أا]ونلاين/iu', $event->location));
    }

    /** What the card's colour stands for: "activities", "meetings" or "online". Its name is messages.events_kind_*. */
    public function kind(): string
    {
        return match (true) {
            $this->isOnline => 'online',
            $this->event->isActivity() => 'activities',
            default => 'meetings',
        };
    }

    public function date(): string
    {
        return $this->event->start->translatedFormat('l j F Y');
    }

    /** "2:00 – 9:00 PM"; both halves keep AM/PM when they differ. */
    public function time(): string
    {
        [$start, $end] = [$this->event->start, $this->event->end];
        $sameHalf = $start->isSameDay($end) && $start->format('A') === $end->format('A');
        $time = $start->translatedFormat($sameHalf ? 'g:i' : 'g:i A').' – '.$end->translatedFormat('g:i A');

        return $start->isSameDay($end)
            ? $time
            : $time.' ('.__('messages.events_until', ['date' => $end->translatedFormat('j F')]).')';
    }

    public function placeText(): string
    {
        return match ($this->place['type']) {
            'zoom' => __('messages.events_on_zoom'),
            'map' => __('messages.events_place_on_map'),
            'link' => __('messages.events_place_link'),
            'empty' => __('messages.events_place_tba'),
            default => $this->event->location,
        };
    }

    public function daysAway(): int
    {
        return max(0, (int) today()->diffInDays($this->event->start->copy()->startOfDay()));
    }

    public function isOver(): bool
    {
        return $this->event->end->isPast();
    }

    /** "Today", "In 11 days", "Happening now". */
    public function countdown(): string
    {
        return match (true) {
            $this->isOver() => __('messages.events_over'),
            $this->event->start->isPast() => __('messages.events_now'),
            default => trans_choice('messages.events_countdown', $this->daysAway()),
        };
    }

    /** A one-time event keeps one address if it is moved; a series needs the date. */
    public function url(): string
    {
        return route('frontend.events.show', array_filter([
            'calendarEvent' => $this->event->id,
            'date' => $this->event->isRecurring() ? $this->event->start->toDateString() : null,
        ]));
    }

    public function icsUrl(): string
    {
        return route('frontend.events.ics', ['calendarEvent' => $this->event->id, 'date' => $this->event->start->toDateString()]);
    }

    /** What is sent along with the link. */
    public function shareText(): string
    {
        return $this->event->title."\n🗓️ ".$this->date()."\n🕒 ".$this->time()."\n📍 ".$this->placeText();
    }

    public function whatsappUrl(): string
    {
        return 'https://wa.me/?text='.rawurlencode($this->shareText()."\n\n".$this->url());
    }

    /** One line for link previews and search results. */
    public function summary(): string
    {
        return implode(' · ', array_filter([
            $this->date(), $this->time(), $this->placeText(),
            mb_strimwidth(trim(preg_replace('/\s+/u', ' ', (string) $this->event->description)), 0, 120, '…'),
        ]));
    }
}
