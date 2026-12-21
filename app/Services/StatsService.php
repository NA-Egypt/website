<?php

namespace App\Services;

use App\Models\CalendarEvent;
use App\Models\City;
use App\Models\DirectOnlineGroup;
use App\Models\Group;
use App\Models\Meeting;
use Illuminate\Support\Facades\Cache;

class StatsService
{
    /**
     * Cache TTL in seconds (30 minutes).
     */
    protected int $ttl = 1800;

    /**
     * Get system statistics (cached).
     */
    public function getStats(bool $refresh = false): array
    {
        $cacheKey = 'na_egypt_public_stats';

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, $this->ttl, function () {
            return $this->computeStats();
        });
    }

    /**
     * Compute statistics from database.
     */
    protected function computeStats(): array
    {
        $weeklyMeetings = Meeting::notMonthlyRecurrent()->inPersonOnly()->where('status', 'available')->count();
        $totalMeetings = Meeting::where('status', 'available')->count();
        $inPersonGroups = Group::inPersonOnly()->count();
        $directOnlineGroups = DirectOnlineGroup::count();
        $totalGroups = $inPersonGroups + $directOnlineGroups;
        $governorates = City::count();

        $upcomingEvents = 0;
        try {
            if (class_exists(CalendarEvent::class)) {
                $upcomingEvents = CalendarEvent::where('start', '>=', now())->count();
            }
        } catch (\Exception $e) {
            $upcomingEvents = 0;
        }

        return [
            'weekly_meetings' => $weeklyMeetings,
            'total_meetings' => $totalMeetings,
            'in_person_groups' => $inPersonGroups,
            'online_groups' => $directOnlineGroups,
            'groups' => $inPersonGroups, // Matching frontpage primary count
            'total_groups' => $totalGroups,
            'governorates' => $governorates,
            'cities' => $governorates,
            'upcoming_events' => $upcomingEvents,
        ];
    }
}
