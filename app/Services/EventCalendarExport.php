<?php

namespace App\Services;

use App\Models\CalendarEvent;
use App\Support\EventPresenter;
use Carbon\CarbonInterface;

/**
 * Hands event dates to people's own calendars: .ics (iPhone, Outlook) and Google.
 * Times go out in UTC, so Egypt's summer time needs no rules on the other side.
 */
class EventCalendarExport
{
    /**
     * @param  iterable<CalendarEvent>  $occurrences
     * @param  string|null  $feedName  Set for a calendar people subscribe to; apps then check it for changes
     */
    public function ics(iterable $occurrences, ?string $feedName = null): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//NA Egypt//Events//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];

        if ($feedName) {
            // The X- lines say the same as the standard ones, for Google and Outlook
            array_push($lines,
                'NAME:'.$this->escape($feedName),
                'X-WR-CALNAME:'.$this->escape($feedName),
                'X-WR-TIMEZONE:Africa/Cairo',
                'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
                'X-PUBLISHED-TTL:PT6H',
            );
        }

        foreach ($occurrences as $event) {
            $show = new EventPresenter($event);
            // One-time events keep their UID when moved, so adding again updates the entry
            $uid = 'event-'.$event->id.($event->isRecurring() ? '-'.$event->start->format('Ymd') : '');

            array_push($lines,
                'BEGIN:VEVENT',
                "UID:{$uid}@naegypt.org",
                'DTSTAMP:'.$this->utc($event->updated_at ?? now()),
                'DTSTART:'.$this->utc($event->start),
                'DTEND:'.$this->utc($event->end),
                'SUMMARY:'.$this->escape($event->title),
                'DESCRIPTION:'.$this->escape($this->notes($show)),
            );
            if ($event->location) {
                $lines[] = 'LOCATION:'.$this->escape($event->location);
            }
            array_push($lines, 'URL:'.$show->url(), 'END:VEVENT');
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map($this->fold(...), $lines))."\r\n";
    }

    public function googleUrl(CalendarEvent $event): string
    {
        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $event->title,
            'dates' => $this->utc($event->start).'/'.$this->utc($event->end),
            'details' => $this->notes(new EventPresenter($event)),
            'location' => (string) $event->location,
        ]);
    }

    private function notes(EventPresenter $show): string
    {
        return implode("\n\n", array_filter([
            // Long text would make the Google link too long to open
            mb_strimwidth(trim((string) $show->event->description), 0, 500, '…'),
            $show->event->organizer,
            $show->url(),
        ]));
    }

    private function utc(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Ymd\THis\Z');
    }

    private function escape(string $text): string
    {
        $text = str_replace(['\\', ';', ',', "\r\n", "\r", "\n"], ['\\\\', '\;', '\,', "\n", "\n", '\n'], $text);

        return preg_replace('/[\x00-\x1F\x7F]/', '', $text);
    }

    /** Lines may hold 75 bytes; longer ones continue after a space, never inside a letter. */
    private function fold(string $line): string
    {
        $parts = [];
        while (strlen($line) > 74) {
            $part = mb_strcut($line, 0, 74, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
        }
        $parts[] = $line;

        return implode("\r\n ", $parts);
    }
}
