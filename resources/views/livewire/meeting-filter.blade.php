@php
    $field = app()->getLocale() === 'ar' ? 'ar_name' : 'en_name';
    $nameOf = fn ($item) => $item->$field;
    $online = $virtualOnly;
    // Both languages, so typing Qena or قنا finds the same row.
    $findBy = fn (...$items) => \App\Support\MeetingSearch::key(...collect($items)->filter()->flatMap(fn ($item) => [$item->ar_name, $item->en_name]));
    $recurrenceName = $recurrence !== 'weekly' ? ($recurrences->firstWhere('id', $recurrence)?->$field ?? $recurrence) : null;

    // Filters chosen in the lists. Search, format and day already show their own state.
    $chips = collect([
        ['label' => $city, 'clear' => "\$set('city', '')"],
        ['label' => $neighborhood, 'clear' => "\$set('neighborhood', '')"],
        ['label' => $group, 'clear' => "\$set('group', '')"],
        ['label' => $serviceBody, 'clear' => "\$set('serviceBody', '')"],
        ['label' => $type ? __('messages.'.$type) : '', 'clear' => "\$set('type', '')"],
        ['label' => $englishOnly ? __('messages.schedule_english') : '', 'clear' => 'toggleEnglishOnly'],
        ['label' => $businessMeetingsOnly ? __('messages.schedule_business') : '', 'clear' => 'toggleBusinessMeetingsOnly'],
        ['label' => $recurrenceName, 'clear' => "\$set('recurrence', 'weekly')"],
    ])->filter(fn ($chip) => filled($chip['label']));

    $moreCount = collect([$group, $serviceBody, $type, $englishOnly, $businessMeetingsOnly, $recurrenceName])->filter()->count();
    $dayLabel = match ($day) {
        'all' => __('messages.schedule_all_days'),
        $todayName => __('messages.Today'),
        default => $day,
    };
@endphp
<div class="meeting-schedule container-fluid px-2 px-sm-3 pb-3">
    <style>
        [x-cloak] { display: none !important; }
        .meeting-schedule { max-width: 1140px; color: #1e293b; }
        .meeting-schedule .ms-panel { display: grid; gap: 10px; }
        .meeting-schedule .ms-control { width: 100%; min-height: 44px; font-size: 16px; color: #1e293b; background-color: #fff; border: 1px solid #94a3b8; border-radius: 10px; padding: 8px 12px; }
        .meeting-schedule select.ms-control { text-overflow: ellipsis; }
        .meeting-schedule .ms-pick-btn { display: flex; align-items: center; justify-content: space-between; gap: 6px; text-align: start; }
        .meeting-schedule .ms-pick-btn > span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .meeting-schedule .ms-pick-btn > i { flex-shrink: 0; font-size: .8rem; color: #475569; }
        .meeting-schedule .ms-more .ms-pick-label { display: block; font-size: .9rem; font-weight: 700; margin-bottom: 4px; }
        .meeting-schedule .ms-week:not(:empty) { margin: 0 0 12px; padding: 10px 14px; background: #eef7fa; border-inline-start: 4px solid #00698f; border-radius: 10px; line-height: 1.6; }
        .meeting-schedule .ms-week:empty { margin: 0; }
        .meeting-schedule .ms-control.is-set { border-color: #00698f; background-color: #eef7fa; font-weight: 700; }
        .meeting-schedule :is(button, a, select, input, summary):focus-visible { outline: 3px solid #00698f; outline-offset: 2px; }
        .meeting-schedule .ms-search { position: relative; }
        .meeting-schedule .ms-search input { padding-inline: 42px 48px; }
        .meeting-schedule .ms-search input::-webkit-search-cancel-button { display: none; }
        .meeting-schedule .ms-search > svg { position: absolute; inset-inline-start: 14px; top: 14px; width: 16px; height: 16px; color: #64748b; pointer-events: none; }
        .meeting-schedule .ms-search button { position: absolute; inset-inline-end: 0; top: 0; width: 44px; height: 44px; border: 0; background: none; color: #475569; font-size: 1.4rem; line-height: 1; }
        .meeting-schedule .ms-format { display: grid; grid-template-columns: 1fr 1fr; border: 1px solid #94a3b8; border-radius: 10px; overflow: hidden; background: #fff; }
        .meeting-schedule .ms-format button { min-height: 44px; border: 0; background: none; font-weight: 700; color: #334155; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
        .meeting-schedule .ms-format button:focus-visible { outline-offset: -4px; }
        .meeting-schedule .ms-format button[aria-pressed="true"] { background: #00698f; color: #fff; }
        .meeting-schedule .ms-format button[aria-pressed="true"]:focus-visible { outline-color: #fff; }
        .meeting-schedule .ms-days { display: flex; gap: 8px; overflow-x: auto; padding: 4px; margin: -4px; scrollbar-width: none; }
        .meeting-schedule .ms-days::-webkit-scrollbar { display: none; }
        .meeting-schedule .ms-days label { flex: 1 0 auto; min-height: 44px; padding: 8px 16px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #cbd5e1; border-radius: 10px; background: #fff; font-weight: 700; color: #334155; white-space: nowrap; cursor: pointer; margin: 0; }
        .meeting-schedule .ms-days input:checked + label { background: #00698f; border-color: #00698f; color: #fff; }
        .meeting-schedule .ms-days input:focus-visible + label { outline: 3px solid #00698f; outline-offset: 1px; }
        .meeting-schedule .ms-place { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; gap: 8px; }
        .meeting-schedule .ms-place.is-online { grid-template-columns: auto; justify-content: start; }
        .meeting-schedule .ms-more-btn { width: auto; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 6px; }
        .meeting-schedule .ms-more { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; padding: 14px; background: #f1f5f9; border-radius: 12px; }
        .meeting-schedule .ms-more label > span { display: block; font-size: .9rem; font-weight: 700; margin-bottom: 4px; }
        .meeting-schedule .ms-more .ms-check { display: flex; align-items: center; gap: 10px; min-height: 44px; font-weight: 600; cursor: pointer; }
        .meeting-schedule .ms-check input { width: 22px; height: 22px; accent-color: #00698f; flex-shrink: 0; }
        .meeting-schedule .ms-summary { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; margin-top: 10px; min-height: 44px; }
        .meeting-schedule .ms-count { font-weight: 800; margin: 0; }
        .meeting-schedule .ms-chip { min-height: 44px; border: 0; background: none; padding: 0; }
        .meeting-schedule .ms-chip > span { display: inline-flex; align-items: center; gap: 8px; padding: 5px 12px; border-radius: 999px; background: #e0f0f5; color: #004b66; font-weight: 700; font-size: .9rem; text-align: start; }
        .meeting-schedule .ms-link { min-height: 44px; border: 0; background: none; padding: 0 6px; color: #00587a; font-weight: 700; text-decoration: underline; }
        .meeting-schedule .ms-share { position: relative; margin-inline-start: auto; }
        .meeting-schedule .ms-share-menu { position: absolute; z-index: 30; inset-inline-end: 0; top: 100%; min-width: 250px; background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; box-shadow: 0 10px 25px rgb(15 23 42 / .15); padding: 6px; }
        .meeting-schedule .ms-share-menu :is(a, button) { width: 100%; min-height: 44px; display: flex; align-items: center; gap: 12px; padding: 8px 12px; border: 0; border-radius: 8px; background: none; color: #1e293b; font-weight: 600; text-decoration: none; text-align: start; }
        .meeting-schedule .ms-share-menu :is(a, button):hover { background: #f1f5f9; }
        .meeting-schedule .ms-zoom { display: flex; align-items: center; gap: 12px; width: 100%; min-height: 52px; margin-bottom: 10px; padding: 8px 14px; border: 2px solid #00698f; border-radius: 12px; background: #fff; color: #00587a; text-align: start; line-height: 1.5; }
        .meeting-schedule .ms-zoom i { font-size: 1.4rem; }
        .meeting-schedule .ms-hint { background: #eef7fa; border-inline-start: 4px solid #00698f; border-radius: 10px; padding: 10px 14px; font-size: .9rem; line-height: 1.6; margin-bottom: 14px; }
        .meeting-schedule .ms-empty { text-align: center; padding: 32px 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; }
        .meeting-schedule .ms-empty h2 { font-size: 1.15rem; font-weight: 800; margin-bottom: 16px; }
        .meeting-schedule .ms-empty-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
        .meeting-schedule .ms-empty-actions button { min-height: 44px; padding: 8px 18px; border-radius: 10px; border: 1px solid #00698f; background: #00698f; color: #fff; font-weight: 700; }
        .meeting-schedule .ms-empty-actions button.is-quiet { background: #fff; color: #00587a; }
        .meeting-schedule .ms-day-title { display: flex; flex-wrap: wrap; align-items: baseline; gap: 10px; margin: 0 0 12px; padding-bottom: 8px; border-bottom: 2px solid #00698f; font-size: 1.3rem; font-weight: 800; color: #004b66; }
        .meeting-schedule .ms-day-title small { font-size: .95rem; font-weight: 600; color: #475569; }
        .meeting-schedule .ms-next-day { display: block; width: 100%; max-width: 420px; min-height: 48px; margin: 0 auto 16px; border: 2px solid #00698f; border-radius: 10px; background: #fff; color: #00587a; font-weight: 800; }
        .meeting-schedule .ms-loading { position: fixed; z-index: 1040; top: 12px; left: 50%; transform: translateX(-50%); margin: 0; padding: 8px 18px; border-radius: 999px; background: #0f172a; color: #fff; font-weight: 700; }
        .meeting-schedule :is(.ms-count, .ms-day-title):focus-visible { outline: 3px solid #00698f; outline-offset: 4px; }
        .meeting-schedule .ms-results { transition: opacity .15s; }
        .meeting-schedule .ms-results.is-loading { opacity: .45; }
        @media (min-width: 768px) {
            .meeting-schedule .ms-panel { grid-template-columns: minmax(0, 1fr) 320px; }
            .meeting-schedule .ms-panel > :is(.ms-days, .ms-place, .ms-more) { grid-column: 1 / -1; }
        }
        @media (prefers-reduced-motion: reduce) { .meeting-schedule .ms-results { transition: none; } }
    </style>

    <div class="ms-panel" x-data="{ more: false }" role="search" aria-label="{{ __('messages.Filter Options') }}">
        <div class="ms-search" id="tour-search">
            <x-fas-search aria-hidden="true" />
            <input type="search" id="search-input-box" class="ms-control" autocomplete="off" enterkeyhint="search"
                   wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('messages.schedule_search') }}" aria-label="{{ __('messages.schedule_search') }}">
            @if($search !== '')
                <button type="button" wire:click="$set('search', '')" aria-label="{{ __('messages.schedule_clear_search') }}">&times;</button>
            @endif
        </div>

        <div class="ms-format" id="tour-format" role="group" aria-label="{{ __('messages.schedule_format') }}">
            <button type="button" wire:click="setFormat('in-person')" aria-pressed="{{ $online ? 'false' : 'true' }}">
                <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>{{ __('messages.schedule_in_person') }}
            </button>
            <button type="button" wire:click="setFormat('online')" aria-pressed="{{ $online ? 'true' : 'false' }}">
                <i class="bi bi-camera-video-fill" aria-hidden="true"></i>{{ __('messages.schedule_online') }}
            </button>
        </div>

        <div class="ms-days" id="tour-day" role="radiogroup" aria-label="{{ __('messages.schedule_day') }}"
             x-data="{ showChosen() {
                 const chosen = $el.querySelector('input:checked + label');
                 if (! chosen) return;
                 const row = $el.getBoundingClientRect(), item = chosen.getBoundingClientRect();
                 $el.scrollLeft += item.left + item.width / 2 - row.left - row.width / 2;
             } }"
             x-init="$nextTick(() => showChosen())" @change="$nextTick(() => showChosen())">
            @foreach($days as $d)
                <input type="radio" class="btn-check" name="day" id="day-{{ $d->id }}" value="{{ $nameOf($d) }}" wire:model.live="day" wire:key="day-{{ $d->id }}">
                <label for="day-{{ $d->id }}" wire:key="day-label-{{ $d->id }}">{{ $nameOf($d) === $todayName ? __('messages.Today') : $nameOf($d) }}</label>
            @endforeach
            <input type="radio" class="btn-check" name="day" id="day-all" value="all" wire:model.live="day" wire:key="day-all">
            <label for="day-all" wire:key="day-label-all">{{ __('messages.schedule_all_days') }}</label>
        </div>

        @php $showPlace = ! $online || $city !== '' || $neighborhood !== ''; @endphp
        <div class="ms-place {{ $showPlace ? '' : 'is-online' }}" id="tour-place">
            @if($showPlace)
                <x-filter.searchable-list field="city" :title="__('messages.City')" :value="$city" wire:key="city-list">
                    @foreach($cities->filter(fn ($c) => $c->meetings_count > 0 || $nameOf($c) === $city)->sortBy($field) as $c)
                        <option value="{{ $nameOf($c) }}" data-find="{{ $findBy($c) }}">{{ $nameOf($c) }}</option>
                    @endforeach
                </x-filter.searchable-list>
                <x-filter.searchable-list field="neighborhood" :title="__('messages.schedule_area')" :value="$neighborhood" wire:key="area-list-{{ $city }}">
                    @foreach($neighborhoods->filter(fn ($n) => $n->meetings_count > 0 || $nameOf($n) === $neighborhood)->sortBy($field)->groupBy('city_id') as $cityId => $areas)
                        @php $areaCity = $cities->firstWhere('id', $cityId); @endphp
                        <optgroup label="{{ $areaCity?->$field }}">
                            @foreach($areas as $area)
                                <option value="{{ $nameOf($area) }}" data-find="{{ $findBy($area, $areaCity) }}">{{ $nameOf($area) }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </x-filter.searchable-list>
            @endif
            <button type="button" class="ms-control ms-more-btn {{ $moreCount ? 'is-set' : '' }}" id="tour-more"
                    @click="more = ! more" :aria-expanded="more.toString()" aria-expanded="false" aria-controls="more-filters">
                <i class="bi bi-sliders" aria-hidden="true"></i>
                <span>{{ __('messages.schedule_more') }}@if($moreCount) ({{ $moreCount }})@endif</span>
            </button>
        </div>

        <div class="ms-more" id="more-filters" x-show="more" x-cloak wire:key="more-filters">
            <label>
                <span>{{ __('messages.schedule_open_or_closed') }}</span>
                <select class="ms-control" wire:model.live="type">
                    <option value="">{{ __('messages.all') }}</option>
                    <option value="open">{{ __('messages.open') }}</option>
                    <option value="closed">{{ __('messages.closed') }}</option>
                </select>
            </label>
            <div>
                <span class="ms-pick-label" aria-hidden="true">{{ __('messages.Group') }}</span>
                <x-filter.searchable-list field="group" :title="__('messages.Group')" :value="$group" :empty="__('messages.all')" wire:key="group-list-{{ $city }}-{{ $neighborhood }}">
                    @foreach($groups->sortBy($field) as $g)
                        <option value="{{ $nameOf($g) }}" data-find="{{ $findBy($g) }}">{{ $nameOf($g) }}</option>
                    @endforeach
                </x-filter.searchable-list>
            </div>
            <div>
                <span class="ms-pick-label" aria-hidden="true">{{ __('messages.Service Body') }}</span>
                <x-filter.searchable-list field="serviceBody" :title="__('messages.Service Body')" :value="$serviceBody" :empty="__('messages.all')" wire:key="body-list">
                    @foreach($serviceBodies as $body)
                        <option value="{{ $nameOf($body) }}" data-find="{{ $findBy($body) }}">{{ $nameOf($body) }}</option>
                    @endforeach
                </x-filter.searchable-list>
            </div>
            <label>
                <span>{{ __('messages.Recurrence') }}</span>
                <select class="ms-control" wire:model.live="recurrence">
                    @foreach($recurrences as $option)
                        <option value="{{ $option->id }}">{{ $option->id === 'weekly' ? __('messages.all') : $nameOf($option) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="ms-check"><input type="checkbox" wire:model.live="englishOnly">{{ __('messages.schedule_english') }}</label>
            <label class="ms-check"><input type="checkbox" wire:model.live="businessMeetingsOnly">{{ __('messages.schedule_business') }}</label>
        </div>
    </div>

    <div class="ms-summary">
        <p class="ms-count" role="status" tabindex="-1">{{ trans_choice('messages.schedule_count', $meetings->count()) }} · {{ $dayLabel }}</p>
        @foreach($chips as $chip)
            <button type="button" class="ms-chip" wire:click="{{ $chip['clear'] }}" wire:key="chip-{{ $chip['clear'] }}"
                    aria-label="{{ __('messages.schedule_remove_filter', ['filter' => $chip['label']]) }}">
                <span>{{ $chip['label'] }} <span aria-hidden="true">&times;</span></span>
            </button>
        @endforeach
        @if($chips->isNotEmpty() || $search !== '')
            <button type="button" class="ms-link" wire:click="clearFilters" wire:key="clear-all">{{ __('messages.schedule_clear_all') }}</button>
        @endif

        @php
            $exportParams = array_filter([
                'day' => $day,
                'city' => $city,
                'neighborhood' => $neighborhood,
                'group' => $group,
                'serviceBody' => $serviceBody,
                'type' => $type,
                'search' => $search,
                'businessMeetingsOnly' => $businessMeetingsOnly,
                'virtualOnly' => $virtualOnly,
                'englishOnly' => $englishOnly,
                'recurrence' => $recurrence !== 'weekly' ? $recurrence : null,
            ]);
        @endphp
        <div class="ms-share" id="tour-share" wire:key="share" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false; $refs.toggle.focus()">
            <button type="button" class="ms-link" x-ref="toggle" @click="menu = ! menu" :aria-expanded="menu.toString()" aria-expanded="false" aria-controls="share-menu">
                {{ __('messages.schedule_download_share') }}
            </button>
            <div class="ms-share-menu" id="share-menu" x-show="menu" x-cloak @click="menu = false">
                <button type="button" data-bs-toggle="modal" data-bs-target="#exportWizardModal"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>{{ __('messages.downloadmeetingspdf') }}</button>
                @if($meetings->isNotEmpty())
                    <a href="{{ route('exportMeetingsToCSV', $exportParams) }}" target="_blank" rel="nofollow"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>{{ __('messages.downloadmeetingscsv') }}</a>
                @endif
                <button type="button" onclick="window.openPageQrModal && window.openPageQrModal()"><i class="bi bi-qr-code" aria-hidden="true"></i>{{ __('messages.meetings_qr') }}</button>
                <button type="button" onclick="window.startMeetingTour()"><i class="bi bi-compass" aria-hidden="true"></i>{{ __('messages.tour_start') }}</button>
            </div>
        </div>
    </div>

    <div wire:ignore wire:key="type-explainer"><x-frontend.meeting-type-explainer /></div>

    @if($online)
        <button type="button" class="ms-zoom" data-zoom-guide wire:key="zoom-guide" onclick="window.openZoomGuide()">
            <i class="bi bi-phone" aria-hidden="true"></i>
            <span><strong>{{ __('messages.zoom_guide_open') }}</strong> {{ __('messages.zoom_guide_open_detail') }}</span>
        </button>
        <div class="ms-hint" id="virtual-meetings-hint" wire:key="virtual-hint">
            <strong>{{ __('messages.virtual_meetings_hint_title') }}</strong>
            <div>{{ __('messages.virtual_meetings_hint') }}</div>
        </div>
    @endif

    <p class="ms-week" role="status" wire:key="week-note">{{ match ($emptyDay) {
        '' => '',
        $todayName => __('messages.schedule_week_today'),
        default => __('messages.schedule_week_day', ['day' => $emptyDay]),
    } }}</p>

    <p class="ms-loading" role="status" wire:loading.delay>{{ __('messages.loading_meetings') }}</p>
    <div class="ms-results" wire:loading.class.delay="is-loading" wire:key="results"
         data-minute="{{ now()->hour * 60 + now()->minute }}" data-rendered="{{ now()->getTimestampMs() }}">
        @if($meetings->isEmpty())
            <div class="ms-empty">
                <h2>{{ trans_choice('messages.schedule_count', 0) }}: {{ collect([$dayLabel, $online ? __('messages.schedule_online') : __('messages.schedule_in_person'), $search !== '' ? '"'.$search.'"' : ''])->merge($chips->pluck('label'))->filter()->implode(' · ') }}</h2>
                <div class="ms-empty-actions">
                    @if($allDaysCount)
                        <button type="button" wire:click="$set('day', 'all')">{{ __('messages.schedule_show_all_days') }} ({{ $allDaysCount }})</button>
                    @endif
                    @if($otherFormatCount)
                        <button type="button" class="{{ $allDaysCount ? 'is-quiet' : '' }}" wire:click="setFormat('{{ $online ? 'in-person' : 'online' }}')">{{ __($online ? 'messages.schedule_show_in_person' : 'messages.schedule_show_online') }} ({{ $otherFormatCount }})</button>
                    @endif
                    <button type="button" class="is-quiet" wire:click="clearFilters">{{ __('messages.schedule_clear_all') }}</button>
                </div>
            </div>
        @else
            @foreach($visibleDays as $dayId => $dayMeetings)
                @php
                    $dayName = $nameOf($dayMeetings->first()->day);
                    $isToday = $dayName === $todayName;
                @endphp
                <div wire:key="day-group-{{ $dayId }}">
                    @if($day === 'all')
                        <h2 class="ms-day-title" tabindex="-1">{{ $isToday ? __('messages.Today').' · '.$dayName : $dayName }}
                            <small>{{ trans_choice('messages.schedule_count', $dayMeetings->count()) }}</small></h2>
                    @endif
                    <x-filter.filter-card :meetings="$dayMeetings" :is-today="$isToday" :first="$loop->first" :day-key="$dayId" :under-day="$day === 'all'" />
                </div>
            @endforeach
            @if($nextDay->isNotEmpty())
                <button type="button" class="ms-next-day" wire:key="next-day"
                        @click="const page = $wire.$el; $wire.showNextDay().then(() => setTimeout(() => [...page.querySelectorAll('.ms-day-title')].at(-1)?.focus()))">
                    {{ __('messages.schedule_show_day', ['day' => $nameOf($nextDay->first()->first()->day)]) }} ({{ $nextDay->first()->count() }})
                </button>
            @endif
        @endif
    </div>

    <!-- Export Wizard Modal -->
    <div class="modal fade" id="exportWizardModal" tabindex="-1" aria-label="{{ __('messages.downloadmeetingspdf') }}" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content glass-card border-0" style="background: #fff !important; border-radius: 20px; overflow: hidden; box-shadow: 0 15px 35px rgba(0,0,0,0.1) !important;">
                <div class="modal-body p-0">
                    <livewire:meeting-export-wizard :isModal="true" />
                </div>
            </div>
        </div>
    </div>

    @script
    <script>
        // Keep "Starts in…", "Happening now" and "Ended" right while the page stays open.
        // Time is counted from the server's clock: older phones get Egypt's summer time wrong.
        (() => {
            const soon = @js(collect(range(0, \App\Support\MeetingStatus::SOON))->map(fn ($n) => trans_choice('messages.schedule_starts_in', max(1, $n))));
            const text = { now: @js(__('messages.schedule_now')), ended: @js(__('messages.schedule_ended')) };
            let rendered = null, since = 0;

            const tick = () => {
                const results = $wire.$el.querySelector('.ms-results');
                if (! results) return;
                if (results.dataset.rendered !== rendered) {
                    rendered = results.dataset.rendered;
                    since = Date.now();
                }
                const minute = Number(results.dataset.minute) + Math.floor((Date.now() - since) / 60000);

                results.querySelectorAll('[data-status]').forEach((badge) => {
                    const left = Number(badge.dataset.start) - minute;
                    const state = minute >= Number(badge.dataset.end) ? 'ended' : left <= 0 ? 'now' : left < soon.length ? 'soon' : 'later';
                    const label = state === 'soon' ? soon[left] : (text[state] || '');
                    if (badge.textContent === label) return;
                    badge.textContent = label;
                    badge.className = 'mcard-status is-' + state;
                    badge.hidden = state === 'later';
                });
            };

            tick();
            const timer = setInterval(tick, 15000);
            document.addEventListener('visibilitychange', tick);
            document.addEventListener('livewire:navigating', () => clearInterval(timer), { once: true });
        })();

        // Removing a filter also removes the button that was pressed. Without this,
        // keyboard and screen-reader users would be sent back to the top of the page.
        Livewire.hook('commit', ({ component, succeed }) => {
            if (component.id !== $wire.$id) return;
            const pressed = document.activeElement;
            if (! $wire.$el.contains(pressed)) return;
            const next = pressed.closest('.ms-search') ? '#search-input-box' : '.ms-count';
            succeed(() => setTimeout(() => {
                if (! pressed.isConnected && document.activeElement === document.body) {
                    $wire.$el.querySelector(next)?.focus();
                }
            }));
        });

        // The menu that opened the PDF window has closed by the time the window does.
        document.getElementById('exportWizardModal').addEventListener('hidden.bs.modal', () => window.focusShareMenu?.());

        window.startMeetingTour = function() {
            if (typeof window.driver === 'undefined' || !window.driver.js) {
                console.error('Driver.js library is not loaded');
                return;
            }

            const isRtl = document.documentElement.dir === 'rtl' || document.body.dir === 'rtl';

            let tourSteps = [
                { element: '#tour-search', popover: { title: @js(__('messages.schedule_tour_search')), description: @js(__('messages.schedule_tour_search_desc')), icon: 'bi-search' } },
                { element: '#tour-format', popover: { title: @js(__('messages.schedule_tour_format')), description: @js(__('messages.schedule_tour_format_desc')), icon: 'bi-camera-video' } },
                { element: '#tour-day', popover: { title: @js(__('messages.schedule_tour_day')), description: @js(__('messages.schedule_tour_day_desc')), icon: 'bi-calendar-week' } },
                { element: '#tour-place', popover: { title: @js(__('messages.schedule_tour_place')), description: @js(__('messages.schedule_tour_place_desc')), icon: 'bi-geo-alt' } },
                { element: '#tour-share', popover: { title: @js(__('messages.schedule_tour_share')), description: @js(__('messages.schedule_tour_share_desc')), icon: 'bi-share' } },
                { element: '#tour-meeting-card', popover: { title: @js(__('messages.tour_meeting_card')), description: @js(__('messages.tour_meeting_card_desc')), icon: 'bi-card-heading' } },
            ];

            // Filter out steps whose element does not exist or is hidden in current DOM
            tourSteps = tourSteps.filter(step => !step.element || (document.querySelector(step.element) && document.querySelector(step.element).offsetParent !== null));

            const nextBtnLabel = isRtl ? '{{ __("messages.tour_next") }} &larr;' : '{{ __("messages.tour_next") }} &rarr;';
            const prevBtnLabel = isRtl ? '&rarr; {{ __("messages.tour_prev") }}' : '&larr; {{ __("messages.tour_prev") }}';

            const driverObj = window.driver.js.driver({
                showProgress: true,
                animate: true,
                progressText: '{!! __("messages.tour_progress_text") !!}',
                nextBtnText: nextBtnLabel,
                prevBtnText: prevBtnLabel,
                doneBtnText: '{{ __("messages.tour_done") }}',
                steps: tourSteps,
                onDestroyed: () => window.focusShareMenu?.(),
                onPopoverRendered: (popover, { state }) => {
                    const currentIndex = state.activeIndex || 0;
                    const totalSteps = tourSteps.length;
                    const percentage = Math.round(((currentIndex + 1) / totalSteps) * 100);

                    // Top visual progress bar
                    let progressBar = popover.wrapper.querySelector('.driver-popover-progress-bar');
                    if (!progressBar) {
                        progressBar = document.createElement('div');
                        progressBar.className = 'driver-popover-progress-bar';
                        progressBar.innerHTML = '<div class="driver-popover-progress-fill"></div>';
                        popover.wrapper.insertBefore(progressBar, popover.wrapper.firstChild);
                    }
                    const fill = progressBar.querySelector('.driver-popover-progress-fill');
                    if (fill) {
                        fill.style.width = percentage + '%';
                    }

                    // Prepend step icon to popover title
                    const currentStep = tourSteps[currentIndex];
                    const iconClass = (currentStep && currentStep.popover && currentStep.popover.icon) || 'bi-info-circle';
                    if (popover.title && !popover.title.querySelector('.step-icon')) {
                        const iconSpan = document.createElement('span');
                        iconSpan.className = 'step-icon';
                        iconSpan.innerHTML = `<i class="bi ${iconClass}"></i>`;
                        popover.title.insertBefore(iconSpan, popover.title.firstChild);
                    }

                    // Keyboard navigation hints footer
                    let keyHints = popover.wrapper.querySelector('.driver-keyboard-hints');
                    if (!keyHints) {
                        keyHints = document.createElement('div');
                        keyHints.className = 'driver-keyboard-hints';
                        keyHints.innerHTML = isRtl 
                            ? '<span><kbd>&larr;</kbd> <kbd>&rarr;</kbd> للتنقل</span><span><kbd>Esc</kbd> لإغلاق</span>'
                            : '<span><kbd>&larr;</kbd> <kbd>&rarr;</kbd> Navigate</span><span><kbd>Esc</kbd> Close</span>';
                        popover.wrapper.appendChild(keyHints);
                    }
                }
            });

            driverObj.drive();
        };
    </script>
    @endscript
</div>
