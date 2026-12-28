<?php

namespace App\Livewire;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Services\MeetingFilterService;
use App\Support\MeetingSearch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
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

    /** "All days" opens on the first days only; each request for more adds one. */
    #[Locked]
    public int $extraDays = 0;

    /** The day that was chosen, while all days are shown because it had nothing to show. */
    #[Locked]
    public string $emptyDay = '';

    /** A place or search was just chosen, so an empty day may open up to the whole week. */
    private bool $placeChanged = false;

    /** Enough meetings to fill the first screens before asking to load more. */
    private const FIRST_MEETINGS = 12;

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
    public function updated($property)
    {
        $this->extraDays = 0;

        if ($property === 'day') {
            $this->emptyDay = '';
        } elseif (in_array($property, ['search', 'city', 'neighborhood', 'group', 'serviceBody'], true)) {
            $this->placeChanged = true;
        }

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

    public function showNextDay()
    {
        $this->extraDays++;
    }

    /**
     * Many places meet once or twice a week. Searching for one on another day showed
     * nothing, as if it had no meetings, so show its whole week instead. The chosen
     * day comes back once it has something to show.
     */
    private function openEmptyDay(MeetingFilterService $service): void
    {
        if ($this->emptyDay !== '') {
            $this->day = $this->emptyDay;
            $this->emptyDay = '';
        }

        if ($this->day === self::ALL_DAYS || ! $this->isNarrowed()) {
            return;
        }

        $week = MeetingSearch::filter($service, ['day' => self::ALL_DAYS] + $this->filters());
        $dayId = Day::where('ar_name', $this->day)->orWhere('en_name', $this->day)->value('id');

        if ($week->isNotEmpty() && ! $week->contains('day_id', $dayId)) {
            $this->emptyDay = $this->day;
            $this->day = self::ALL_DAYS;
        }
    }

    private function filters(): array
    {
        return $this->only([
            'day', 'serviceBody', 'group', 'neighborhood', 'city', 'type', 'search',
            'virtualOnly', 'englishOnly', 'businessMeetingsOnly', 'recurrence',
        ]);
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
        $this->emptyDay = '';
        $this->extraDays = 0;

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

        // Back to the plain address, so a bookmark opens on its own day, not this one.
        $this->js("setTimeout(() => window.history.replaceState(window.history.state, '', window.location.pathname))");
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

    /** Online meetings have no city or area, so choosing Online drops both. */
    public function setFormat(string $format)
    {
        $this->virtualOnly = $format === 'online';
        $this->extraDays = 0;
        $this->placeChanged = true;

        if ($this->virtualOnly) {
            $this->city = '';
            $this->neighborhood = '';
        }
    }

    /** Business meetings are monthly, so today alone would usually be empty. */
    public function updatedBusinessMeetingsOnly($value)
    {
        if ($value) {
            $this->emptyDay = '';
            $this->day = self::ALL_DAYS;
        }
    }

    public function toggleVirtualOnly()
    {
        $this->setFormat($this->virtualOnly ? 'in-person' : 'online');
    }

    public function toggleEnglishOnly()
    {
        $this->englishOnly = ! $this->englishOnly;
        $this->extraDays = 0;
    }

    public function toggleBusinessMeetingsOnly()
    {
        $this->businessMeetingsOnly = ! $this->businessMeetingsOnly;
        $this->extraDays = 0;
        $this->updatedBusinessMeetingsOnly($this->businessMeetingsOnly);
    }

    /** Filters add up. A new city only drops an area or group that isn't in it. */
    public function updatedCity()
    {
        $this->sanitizeInput();

        if ($this->city === '') {
            return;
        }

        $inCity = fn ($q) => $this->whereNamed($q, $this->city);

        if ($this->neighborhood !== '' && ! $this->whereNamed(Neighborhood::query(), $this->neighborhood)->whereHas('city', $inCity)->exists()) {
            $this->neighborhood = '';
        }

        if ($this->group !== '' && ! $this->whereNamed(Group::query(), $this->group)->whereHas('neighborhood.city', $inCity)->exists()) {
            $this->group = '';
        }
    }

    public function updatedNeighborhood()
    {
        $this->sanitizeInput();

        if ($this->neighborhood === '' || $this->group === '') {
            return;
        }

        $inArea = fn ($q) => $this->whereNamed($q, $this->neighborhood);

        if (! $this->whereNamed(Group::query(), $this->group)->whereHas('neighborhood', $inArea)->exists()) {
            $this->group = '';
        }
    }

    private function whereNamed($query, string $name)
    {
        return $query->where(fn ($q) => $q->where('ar_name', $name)->orWhere('en_name', $name));
    }

    public function render(MeetingFilterService $filterService)
    {
        $this->normalizeFilters();

        if ($this->placeChanged) {
            $this->openEmptyDay($filterService);
        }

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

        $filters = $this->filters();

        // The week starts on today, so the next days come first.
        $todayIndex = (int) $days->search(fn ($d) => $d->en_name === now()->format('l'));
        $days = $days->slice($todayIndex)->concat($days->slice(0, $todayIndex))->values();

        $dayOrder = $days->pluck('id')->flip();

        // Sorted here, not in the shared service: the mobile app's API uses that service too.
        $meetings = MeetingSearch::filter($filterService, $filters)
            ->sortBy([
                fn ($a, $b) => $dayOrder->get($a->day_id) <=> $dayOrder->get($b->day_id),
                ['start_time', 'asc'],
            ])
            ->values();

        // When nothing matches, only offer a way out that has meetings behind it.
        $allDaysCount = $otherFormatCount = 0;
        if ($meetings->isEmpty()) {
            $wholeWeek = ['day' => self::ALL_DAYS] + $filters;
            $otherFormat = ['virtualOnly' => ! $this->virtualOnly, 'city' => '', 'neighborhood' => ''];

            if ($this->day !== self::ALL_DAYS) {
                $allDaysCount = MeetingSearch::filter($filterService, $wholeWeek)->count();
            }

            $otherFormatCount = MeetingSearch::filter($filterService, $otherFormat + $filters)->count();
            if (! $otherFormatCount && $this->isNarrowed()) {
                $otherFormatCount = MeetingSearch::filter($filterService, $otherFormat + $wholeWeek)->count();
            }
        }

        // Whole days at a time: enough to fill the first screens, then one more per request.
        $byDay = $meetings->groupBy('day_id');
        $firstDays = 0;
        for ($shown = 0; $shown < self::FIRST_MEETINGS && $firstDays < $byDay->count(); $firstDays++) {
            $shown += $byDay->values()[$firstDays]->count();
        }
        $visibleDays = $byDay->take($firstDays + $this->extraDays);
        $nextDay = $byDay->slice($visibleDays->count(), 1);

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
            'visibleDays' => $visibleDays,
            'nextDay' => $nextDay,
            'todayName' => $this->todayName(),
            'allDaysCount' => $allDaysCount,
            'otherFormatCount' => $otherFormatCount,
            'emptyDay' => $this->emptyDay,
            'recurrences' => $recurrences,
        ]);
    }
}
