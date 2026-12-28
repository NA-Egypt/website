<?php

namespace App\Support;

use App\Models\Meeting;
use Carbon\CarbonInterface;

/**
 * Where a meeting stands right now on today's schedule: on, starting soon,
 * later or over. Used by the website's schedule only.
 */
class MeetingStatus
{
    /** Minutes before the start when a card begins to count down. */
    public const SOON = 90;

    private function __construct(
        public readonly string $state,
        public readonly int $start,
        public readonly int $end,
        public readonly int $minutesLeft,
    ) {}

    /**
     * Null when we can't say: the meeting is suspended, is not on this week, or
     * meets at a different time this week.
     */
    public static function of(Meeting $meeting, CarbonInterface $now): ?self
    {
        if ($meeting->status === 'suspended' || ! self::isOnToday($meeting, $now)) {
            return null;
        }

        $start = self::minutes($meeting->start_time);
        $end = self::minutes($meeting->end_time);

        if ($meeting->relationLoaded('recurring_variations')) {
            foreach ($meeting->getRelation('recurring_variations') as $variation) {
                $sameTime = self::minutes($variation->start_time) === $start && self::minutes($variation->end_time) === $end;
                if (! $sameTime && self::isOnToday($variation, $now)) {
                    return null;
                }
            }
        }

        if ($end <= $start) {
            $end += 24 * 60; // runs past midnight
        }

        $minute = $now->hour * 60 + $now->minute;
        $state = match (true) {
            $minute >= $end => 'ended',
            $minute >= $start => 'now',
            $start - $minute <= self::SOON => 'soon',
            default => 'later',
        };

        return new self($state, $start, $end, max(0, $start - $minute));
    }

    public function label(): string
    {
        return match ($this->state) {
            'ended' => __('messages.schedule_ended'),
            'now' => __('messages.schedule_now'),
            'soon' => trans_choice('messages.schedule_starts_in', $this->minutesLeft),
            default => '',
        };
    }

    /** Weekly meetings are always on; the rest only in their weeks of the month. */
    private static function isOnToday(Meeting $meeting, CarbonInterface $now): bool
    {
        $recurrence = $meeting->recurrence;

        if (empty($recurrence) || in_array('weekly', $recurrence, true)) {
            return true;
        }

        $week = ['1st', '2nd', '3rd', '4th', '5th'][intdiv($now->day - 1, 7)];
        $isLast = $now->day + 7 > $now->daysInMonth;

        return in_array($week, $recurrence, true) || ($isLast && in_array('last', $recurrence, true));
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
