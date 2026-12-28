<?php

namespace App\Livewire;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Services\MeetingFilterService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

class MeetingFilter extends Component
{
    /** Kept in the address as day=all, so a refresh or shared link still shows every day. */
    private const ALL_DAYS = 'all';

    #[Url]
    public $day = '';

    #[Url]
    public $serviceBody = '';

    #[Url]
    public $group = '';

    #[Url]
    public $city = '';

    #[Url]
    public $neighborhood = '';

    #[Url]
    public $type = '';

    #[Url(except: '')]
    public $search = '';

    #[Url]
    public $virtualOnly = false;

    #[Url]
    public $englishOnly = false;

    #[Url]
    public $businessMeetingsOnly = false;

    #[Url]
    public $recurrence = 'weekly';

    public function mount()
    {
        $this->sanitizeInput();

        if ($this->day === '') {
            // A link to a place or a search should show its whole week; a plain visit starts on today.
            $this->day = $this->isNarrowed() || $this->businessMeetingsOnly ? self::ALL_DAYS : $this->todayName();
        }

        $this->normalizeFilters();
    }

    /**
     * Livewire leaves a value out of the address when it equals the one the page
     * opened with, so "Cairo, today" would reopen as "Cairo, all days". Keep the
     * day in the address whenever a place or search is chosen.
     */
    public function updated()
    {
        if ($this->isNarrowed()) {
            $this->js(<<<'JS'
                setTimeout(() => {
                    const url = new URL(window.location.href);
                    if (url.searchParams.get('day') !== $wire.day) {
                        url.searchParams.set('day', $wire.day);
                        window.history.replaceState(window.history.state, '', url);
                    }
                })
            JS);
        }
    }

    private function isNarrowed(): bool
    {
        return $this->city !== '' || $this->neighborhood !== '' || $this->group !== ''
            || $this->serviceBody !== '' || $this->search !== '';
    }

    private function todayName(): string
    {
        $englishDay = now()->format('l');
        $today = Day::where('en_name', $englishDay)->first();

        if (! $today) {
            return $englishDay;
        }

        return app()->getLocale() === 'ar' ? $today->ar_name : $today->en_name;
    }

    public function clearFilters()
    {
        $this->day = $this->todayName();

        $this->serviceBody = '';
        $this->group = '';
        $this->city = '';
        $this->neighborhood = '';
        $this->type = '';
        $this->search = '';
        $this->virtualOnly = false;
        $this->englishOnly = false;
        $this->businessMeetingsOnly = false;
        $this->recurrence = 'weekly';
    }

    /**
     * Filters arrive from the URL and from the browser untyped; bots send
     * arrays and the like. Anything that isn't plain text (or a flag) is dropped.
     */
    private function sanitizeInput(): void
    {
        foreach (['day', 'serviceBody', 'group', 'city', 'neighborhood', 'type', 'search'] as $field) {
            $value = $this->{$field};
            $this->{$field} = is_scalar($value) ? mb_substr((string) $value, 0, 200) : '';
        }

        if (! is_string($this->recurrence) || $this->recurrence === '') {
            $this->recurrence = 'weekly';
        }

        foreach (['virtualOnly', 'englishOnly', 'businessMeetingsOnly'] as $flag) {
            $this->{$flag} = is_scalar($this->{$flag}) && filter_var($this->{$flag}, FILTER_VALIDATE_BOOLEAN);
        }

        // The helpline bar, the footer and WhatsApp messages already sent link to ?type=online.
        if ($this->type === 'online') {
            $this->type = '';
            $this->virtualOnly = true;
        }
    }

    private function normalizeFilters()
    {
        $this->sanitizeInput();

        $locale = app()->getLocale();
        $targetField = $locale === 'ar' ? 'ar_name' : 'en_name';

        if ($this->day === '') {
            $this->day = self::ALL_DAYS;
        }

        if ($this->day !== self::ALL_DAYS) {
            $dayObj = Day::where('ar_name', $this->day)->orWhere('en_name', $this->day)->first();
            if ($dayObj) {
                $this->day = $dayObj->$targetField;
            }
        }

        if (! empty($this->city)) {
            $cityObj = City::where('ar_name', $this->city)->orWhere('en_name', $this->city)->first();
            if ($cityObj) {
                $this->city = $cityObj->$targetField;
            }
        }

        if (! empty($this->group)) {
            $groupObj = Group::where('ar_name', $this->group)->orWhere('en_name', $this->group)->first();
            if ($groupObj) {
                $this->group = $groupObj->$targetField;
            }
        }

        if (! empty($this->serviceBody)) {
            $sbObj = ServiceBody::where('ar_name', $this->serviceBody)->orWhere('en_name', $this->serviceBody)->first();
            if ($sbObj) {
                $this->serviceBody = $sbObj->$targetField;
            }
        }

        if (! empty($this->neighborhood)) {
            $nObj = Neighborhood::where('ar_name', $this->neighborhood)->orWhere('en_name', $this->neighborhood)->first();
            if ($nObj) {
                $this->neighborhood = $nObj->$targetField;
            }
        }
    }

    public function updatedVirtualOnly($value)
    {
        if ($value) {
            $this->englishOnly = false;
            $this->businessMeetingsOnly = false;
        }
    }

    public function updatedEnglishOnly($value)
    {
        if ($value) {
            $this->virtualOnly = false;
            $this->businessMeetingsOnly = false;
        }
    }

    public function updatedBusinessMeetingsOnly($value)
    {
        if ($value) {
            $this->virtualOnly = false;
            $this->englishOnly = false;
            $this->day = self::ALL_DAYS;
        }
    }

    public function toggleVirtualOnly()
    {
        $this->virtualOnly = ! $this->virtualOnly;
        if ($this->virtualOnly) {
            $this->englishOnly = false;
            $this->businessMeetingsOnly = false;
        }
    }

    public function toggleEnglishOnly()
    {
        $this->englishOnly = ! $this->englishOnly;
        if ($this->englishOnly) {
            $this->virtualOnly = false;
            $this->businessMeetingsOnly = false;
        }
    }

    public function toggleBusinessMeetingsOnly()
    {
        $this->businessMeetingsOnly = ! $this->businessMeetingsOnly;
        if ($this->businessMeetingsOnly) {
            $this->virtualOnly = false;
            $this->englishOnly = false;
            $this->day = self::ALL_DAYS;
        }
    }

    public function updatedCity($value)
    {
        if ($value !== '') {
            $this->day = self::ALL_DAYS;
            $this->serviceBody = '';
            $this->neighborhood = '';
            $this->group = '';
            $this->type = '';
            $this->search = '';
            $this->virtualOnly = false;
            $this->englishOnly = false;
            $this->businessMeetingsOnly = false;
            $this->recurrence = 'weekly';
        } else {
            // When City changes, clear the neighborhood since the available list changes
            $this->neighborhood = '';
            $this->group = '';
        }
    }

    public function updatedNeighborhood($value)
    {
        if ($value !== '') {
            $this->day = self::ALL_DAYS;
            $this->serviceBody = '';
            $this->city = '';
            $this->group = '';
            $this->type = '';
            $this->search = '';
            $this->virtualOnly = false;
            $this->englishOnly = false;
            $this->businessMeetingsOnly = false;
            $this->recurrence = 'weekly';
        } else {
            $this->group = '';
        }
    }

    public function updatedGroup($value)
    {
        if ($value !== '') {
            $this->day = self::ALL_DAYS;
            $this->serviceBody = '';
            $this->city = '';
            $this->neighborhood = '';
            $this->type = '';
            $this->search = '';
            $this->virtualOnly = false;
            $this->englishOnly = false;
            $this->businessMeetingsOnly = false;
            $this->recurrence = 'weekly';
        }
    }

    public function updatedServiceBody($value)
    {
        if ($value !== '') {
            $this->day = self::ALL_DAYS;
            $this->group = '';
            $this->city = '';
            $this->neighborhood = '';
            $this->type = '';
            $this->search = '';
            $this->virtualOnly = false;
            $this->englishOnly = false;
            $this->businessMeetingsOnly = false;
            $this->recurrence = 'weekly';
        }
    }

    public function render(MeetingFilterService $filterService)
    {
        $this->normalizeFilters();

        $days = Cache::remember('meetings_filter_days', 3600, function () {
            return Day::withCount(['meetings' => fn ($q) => $q->notMonthlyRecurrent()])->get();
        });

        $serviceBodies = Cache::remember('meetings_filter_service_bodies', 3600, function () {
            return ServiceBody::withCount(['meetings' => fn ($q) => $q->notMonthlyRecurrent()])->get();
        });

        $field = app()->getLocale() === 'ar' ? 'ar_name' : 'en_name';

        // Optimized Groups Query with Redis Caching for default load
        if (empty($this->city) && empty($this->neighborhood)) {
            $groups = Cache::remember('meetings_filter_base_groups', 3600, function () {
                return Group::withCount(['meetings' => fn ($q) => $q->notMonthlyRecurrent()])->get();
            });
        } else {
            $groupsQuery = Group::withCount(['meetings' => fn ($q) => $q->notMonthlyRecurrent()]);
            if ($this->neighborhood) {
                $groupsQuery->whereHas('neighborhood', fn ($q) => $q->where($field, $this->neighborhood));
            } elseif ($this->city) {
                $groupsQuery->whereHas('neighborhood.city', fn ($q) => $q->where($field, $this->city));
            }
            $groups = $groupsQuery->get();
        }

        // Optimized Neighborhoods Query with Redis Caching for default load
        if (empty($this->city)) {
            $neighborhoods = Cache::remember('meetings_filter_base_neighborhoods', 3600, function () {
                return Neighborhood::withCount(['meetings' => fn ($q) => $q->notMonthlyRecurrent()])->get();
            });
        } else {
            $neighborhoodsQuery = Neighborhood::withCount(['meetings' => fn ($q) => $q->notMonthlyRecurrent()]);
            $neighborhoodsQuery->whereHas('city', fn ($q) => $q->where($field, $this->city));
            $neighborhoods = $neighborhoodsQuery->get();
        }

        $cities = Cache::remember('meetings_filter_cities', 3600, function () {
            return City::leftJoin('neighborhoods', 'cities.id', '=', 'neighborhoods.city_id')
                ->leftJoin('groups', 'neighborhoods.id', '=', 'groups.neighborhood_id')
                ->leftJoin('meetings', function ($join) {
                    $join->on('groups.id', '=', 'meetings.group_id')
                        ->where(function ($q) {
                            $q->whereNull('meetings.recurrence')
                                ->orWhere(function ($sub) {
                                    foreach (['1st', '2nd', '3rd', '4th', '5th', 'last'] as $item) {
                                        $sub->where('meetings.recurrence', 'not like', '%"'.$item.'"%');
                                    }
                                });
                        })
                        ->whereNotExists(function ($sub) {
                            $sub->select(DB::raw(1))
                                ->from('meeting_topic')
                                ->join('topics', 'meeting_topic.topic_id', '=', 'topics.id')
                                ->whereRaw('meeting_topic.meeting_id = meetings.id')
                                ->where('topics.en_name', 'Group Business Meeting');
                        });
                })
                ->select('cities.id', 'cities.ar_name', 'cities.en_name', DB::raw('COUNT(meetings.id) as meetings_count'))
                ->groupBy('cities.id', 'cities.ar_name', 'cities.en_name')
                ->get();
        });

        $openCount = Cache::remember('meetings_filter_open_count', 3600, function () {
            return Meeting::where('type', 'open')->notMonthlyRecurrent()->count();
        });

        $closedCount = Cache::remember('meetings_filter_closed_count', 3600, function () {
            return Meeting::where('type', 'closed')->notMonthlyRecurrent()->count();
        });

        $onlineCount = Cache::remember('meetings_filter_online_count', 3600, function () {
            return Meeting::where(function ($bigQ) {
                $bigQ->whereHas('group', function ($q) {
                    $q->whereIn('group_type', ['اونلاين', 'اون لاين', 'online'])
                        ->where(function ($sub) {
                            $sub->whereNull('location')
                                ->orWhere(function ($sub2) {
                                    $sub2->where('location', 'not like', '%map%')
                                        ->where('location', 'not like', '%goo.gl%');
                                });
                        });
                })->orWhereNotNull('direct_online_group_id');
            })->notMonthlyRecurrent()->count();
        });

        $filters = [
            'day' => $this->day,
            'serviceBody' => $this->serviceBody,
            'group' => $this->group,
            'neighborhood' => $this->neighborhood,
            'city' => $this->city,
            'type' => $this->type,
            'search' => $this->search,
            'virtualOnly' => $this->virtualOnly,
            'englishOnly' => $this->englishOnly,
            'businessMeetingsOnly' => $this->businessMeetingsOnly,
            'recurrence' => $this->recurrence,
        ];

        // Sorted here, not in the shared service: the mobile app's API uses that service too.
        $meetings = $filterService->filterMeetings($filters)
            ->sortBy([['day_id', 'asc'], ['start_time', 'asc']])
            ->values();

        $recurrences = collect([
            (object) ['id' => 'weekly', 'en_name' => 'Weekly Meetings', 'ar_name' => 'اجتماعات أسبوعية'],
            (object) ['id' => 'monthly', 'en_name' => 'Monthly Meetings', 'ar_name' => 'اجتماعات شهرية'],
            (object) ['id' => '1st', 'en_name' => '1st Week', 'ar_name' => 'الأسبوع الأول'],
            (object) ['id' => '2nd', 'en_name' => '2nd Week', 'ar_name' => 'الأسبوع الثاني'],
            (object) ['id' => '3rd', 'en_name' => '3rd Week', 'ar_name' => 'الأسبوع الثالث'],
            (object) ['id' => '4th', 'en_name' => '4th Week', 'ar_name' => 'الأسبوع الرابع'],
            (object) ['id' => '5th', 'en_name' => '5th Week', 'ar_name' => 'الأسبوع الخامس'],
            (object) ['id' => 'last', 'en_name' => 'Last Week', 'ar_name' => 'الأسبوع الأخير'],
        ]);

        return view('livewire.meeting-filter', [
            'day' => $this->day,
            'serviceBody' => $this->serviceBody,
            'group' => $this->group,
            'city' => $this->city,
            'neighborhood' => $this->neighborhood,
            'type' => $this->type,
            'search' => $this->search,
            'virtualOnly' => $this->virtualOnly,
            'englishOnly' => $this->englishOnly,
            'businessMeetingsOnly' => $this->businessMeetingsOnly,
            'recurrence' => $this->recurrence,
            'meetings' => $meetings,
            'days' => $days,
            'serviceBodies' => $serviceBodies,
            'groups' => $groups,
            'cities' => $cities,
            'neighborhoods' => $neighborhoods,
            'openCount' => $openCount,
            'closedCount' => $closedCount,
            'onlineCount' => $onlineCount,
            'recurrences' => $recurrences,
        ]);
    }
}
