<x-frontend.layout :title="__('messages.events_page_title')" :description="__('messages.events_page_description')">
    @php
        $canCreateEvent = auth()->check() && (
            auth()->user()->can('create calendar events') ||
            auth()->user()->hasRole('Committees') ||
            auth()->user()->hasRole('ServiceBody') ||
            auth()->user()->hasRole('rsc') ||
            auth()->user()->hasRole('super admin')
        );
        $canManageAllEvents = auth()->check() && (
            auth()->user()->can('manage calendar events') ||
            auth()->user()->hasRole('rsc') ||
            auth()->user()->hasRole('super admin')
        );
    @endphp

    <x-section-head>{{ __('messages.Events') }}</x-section-head>

    <div class="container my-3 my-md-4 ev-page" id="eventsPage">
        {{-- Flash Messages --}}
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-check-circle-fill text-success fs-5"></i>
                <div class="fw-semibold">{{ session('success') }}</div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill text-danger fs-5"></i>
                <div class="fw-semibold">{{ session('error') }}</div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="ev-top">
            <nav class="ev-views" aria-label="{{ __('messages.events_views') }}">
                @foreach(['activities' => $activities->count(), 'meetings' => $meetings->count(), 'calendar' => null] as $key => $count)
                    <a href="{{ request()->fullUrlWithQuery(['view' => $key]) }}" data-view="{{ $key }}" @if($view === $key) aria-current="page" @endif>
                        {{ __("messages.events_{$key}") }}
                        @if($count !== null)<span class="ev-count" data-count="{{ $key }}">{{ $count }}</span>@endif
                    </a>
                @endforeach
            </nav>

            @if($canCreateEvent)
                <button type="button" class="btn btn-primary rounded-pill px-4 fw-semibold ev-add" @if($view === 'calendar') hidden @endif data-event-action="create">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>{{ __('messages.add_event') }}
                </button>
            @endif
        </div>

        <div class="ev-tools" id="eventTools" role="search" @if($view === 'calendar') hidden @endif>
            <div class="ev-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" id="eventSearch" autocomplete="off" enterkeyhint="search"
                       placeholder="{{ __('messages.events_search') }}" aria-label="{{ __('messages.events_search') }}">
                <button type="button" id="eventSearchClear" aria-label="{{ __('messages.events_clear_search') }}" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <div class="ev-filters" role="group" aria-label="{{ __('messages.events_filters') }}">
                <button type="button" data-days="7" aria-pressed="false">{{ __('messages.events_next_7') }}</button>
                <button type="button" data-days="30" aria-pressed="false">{{ __('messages.events_next_30') }}</button>
                <button type="button" data-online aria-pressed="false"><i class="bi bi-camera-video" aria-hidden="true"></i> {{ __('messages.events_online') }}</button>
            </div>
            <p class="visually-hidden" id="eventStatus" role="status"></p>
        </div>

        {{-- Activities: the next one on its own, the rest by month --}}
        <section id="view-activities" data-panel="activities" aria-label="{{ __('messages.events_activities') }}" @if($view !== 'activities') hidden @endif>
            @if($activities->isEmpty())
                <div class="ev-empty">
                    <i class="bi bi-calendar-heart" aria-hidden="true"></i>
                    <h2>{{ __('messages.events_no_activities') }}</h2>
                    <p>{{ __('messages.events_no_activities_hint') }}</p>
                    @if($meetings->isNotEmpty())
                        <a class="ev-btn" href="{{ request()->fullUrlWithQuery(['view' => 'meetings']) }}" data-view-link="meetings">{{ __('messages.events_see_meetings') }}</a>
                    @endif
                </div>
                <x-frontend.event-follow />
            @else
                <x-frontend.event-card :event="$activities->first()" :can-edit="$canManageAllEvents || ($canCreateEvent && (int) $activities->first()->user_id === (int) auth()->id())" next-up />
                <x-frontend.event-follow />

                @foreach($activities->skip(1)->groupBy(fn ($event) => $event->start->format('Y-m')) as $monthEvents)
                    <div class="ev-month">
                        <h2>{{ $monthEvents->first()->start->translatedFormat('F Y') }}</h2>
                        @foreach($monthEvents as $event)
                            <x-frontend.event-card :event="$event" :can-edit="$canManageAllEvents || ($canCreateEvent && (int) $event->user_id === (int) auth()->id())" />
                        @endforeach
                    </div>
                @endforeach
            @endif
        </section>

        {{-- Service meetings: one card per series, on its next date --}}
        <section id="view-meetings" data-panel="meetings" aria-label="{{ __('messages.events_meetings') }}" @if($view !== 'meetings') hidden @endif>
            @if($meetings->isEmpty())
                <div class="ev-empty">
                    <i class="bi bi-calendar-x" aria-hidden="true"></i>
                    <h2>{{ __('messages.events_no_meetings') }}</h2>
                </div>
            @else
                <p class="ev-intro">{{ __('messages.events_meetings_intro') }}</p>
                @foreach($meetings as $event)
                    <x-frontend.event-card :event="$event" :can-edit="$canManageAllEvents || ($canCreateEvent && (int) $event->user_id === (int) auth()->id())" />
                @endforeach
            @endif
        </section>

        <div class="ev-empty" id="eventNoMatch" hidden>
            <i class="bi bi-search" aria-hidden="true"></i>
            <h2>{{ __('messages.events_no_match') }}</h2>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <button type="button" class="ev-btn" id="eventOther" hidden></button>
                <button type="button" class="ev-btn ev-btn-quiet" id="eventReset">{{ __('messages.events_clear_filters') }}</button>
            </div>
        </div>

        <section id="view-calendar" data-panel="calendar" aria-label="{{ __('messages.events_calendar') }}" @if($view !== 'calendar') hidden @endif>
            <div
                data-vue-app="EventsCalendar"
                data-fetch-url="{{ route('web-calendar-events.index') }}"
                data-store-url="{{ route('web-calendar-events.store') }}"
                data-locale="{{ app()->getLocale() }}"
                data-organizer-groups='@json($organizerGroups)'
                data-default-organizer="{{ $defaultOrganizer }}"
                @if($canCreateEvent) data-can-create data-csrf-token="{{ csrf_token() }}" @endif
                @if($canManageAllEvents) data-can-manage @endif
                @if(auth()->check()) data-user-id="{{ auth()->id() }}" @endif
                class="w-100"
            ></div>
        </section>
    </div>

    <x-frontend.event-styles />

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const page = document.getElementById('eventsPage');
            const $ = (id) => document.getElementById(id);
            const input = $('eventSearch');
            const links = [...page.querySelectorAll('[data-view]')];
            const panels = [...page.querySelectorAll('[data-panel]')];
            const dayButtons = [...page.querySelectorAll('[data-days]')];
            const onlineButton = page.querySelector('[data-online]');
            const text = {{ Js::from(['results' => __('messages.events_results'), 'other' => __('messages.events_found_other'), 'activities' => __('messages.events_activities'), 'meetings' => __('messages.events_meetings')]) }};

            // Spelling variants people type for the same word: أ/ا, ة/ه, ى/ي, accents, Arabic digits
            const plain = (value) => value.toLowerCase()
                .normalize('NFKD').replace(/[\u0300-\u036f\u0610-\u061a\u064b-\u065f\u0670\u0640]/g, '')
                .replace(/[\u0671]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
                .replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit));

            const cards = [...page.querySelectorAll('.ev-card')].map((el) => ({
                el,
                id: Number(el.dataset.id),
                panel: el.closest('[data-panel]').dataset.panel,
                text: plain(el.dataset.search),
                days: Number(el.dataset.daysAway),
                online: 'isOnline' in el.dataset,
            }));

            const state = {};
            let outdated = false;

            function readUrl() {
                const params = new URLSearchParams(location.search);
                state.view = panels.some((panel) => panel.dataset.panel === params.get('view')) ? params.get('view') : 'activities';
                state.q = params.get('q') || '';
                state.days = dayButtons.some((button) => button.dataset.days === params.get('days')) ? params.get('days') : '';
                state.online = params.get('online') === '1';
            }

            function urlFor(view) {
                const url = new URL(location.href);
                const set = (key, value) => value ? url.searchParams.set(key, value) : url.searchParams.delete(key);
                set('view', view === 'activities' ? '' : view);
                set('q', state.q.trim());
                set('days', state.days);
                set('online', state.online ? '1' : '');
                return url;
            }

            function render() {
                const words = plain(state.q).split(/\s+/).filter(Boolean);
                const found = { activities: 0, meetings: 0 };

                cards.forEach((card) => {
                    const match = words.every((word) => card.text.includes(word))
                        && (!state.days || card.days <= Number(state.days))
                        && (!state.online || card.online);
                    card.el.hidden = !match;
                    if (match) found[card.panel]++;
                });
                page.querySelectorAll('.ev-month').forEach((month) => {
                    month.hidden = !month.querySelector('.ev-card:not([hidden])');
                });

                const filtering = Boolean(words.length || state.days || state.online);
                const noMatch = filtering && found[state.view] === 0;
                panels.forEach((panel) => {
                    panel.hidden = panel.dataset.panel !== state.view || noMatch;
                });
                links.forEach((link) => {
                    link.href = urlFor(link.dataset.view);
                    if (link.dataset.view === state.view) link.setAttribute('aria-current', 'page');
                    else link.removeAttribute('aria-current');
                });
                page.querySelectorAll('[data-count]').forEach((count) => { count.textContent = found[count.dataset.count]; });

                $('eventTools').hidden = state.view === 'calendar';
                // The calendar has its own button, which adds on the chosen day
                page.querySelector('.ev-add')?.toggleAttribute('hidden', state.view === 'calendar');
                $('eventNoMatch').hidden = !noMatch;
                const other = state.view === 'activities' ? 'meetings' : 'activities';
                $('eventOther').hidden = !found[other];
                $('eventOther').textContent = text.other.replace(':section', text[other]).replace(':count', found[other]);
                $('eventOther').dataset.go = other;

                if (input.value !== state.q) input.value = state.q;
                $('eventSearchClear').hidden = !state.q;
                dayButtons.forEach((button) => button.setAttribute('aria-pressed', button.dataset.days === state.days));
                onlineButton.setAttribute('aria-pressed', state.online);
                $('eventStatus').textContent = filtering && state.view !== 'calendar' ? text.results.replace(':count', found[state.view]) : '';
            }

            // Changing section adds a step for the Back button; filtering does not
            function go(view) {
                if (outdated && view !== 'calendar') return location.assign(urlFor(view));
                if (view !== state.view) history.pushState(null, '', urlFor(view));
                state.view = view;
                render();
            }
            function filter(changes) {
                Object.assign(state, changes);
                history.replaceState(history.state, '', urlFor(state.view));
                render();
            }

            page.addEventListener('click', function (e) {
                const link = e.target.closest('[data-view], [data-view-link]');
                if (link && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
                    e.preventDefault();
                    go(link.dataset.view || link.dataset.viewLink);
                }
            });
            window.addEventListener('popstate', function () { readUrl(); render(); });
            input.addEventListener('input', () => filter({ q: input.value }));
            $('eventSearchClear').addEventListener('click', function () { filter({ q: '' }); input.focus(); });
            dayButtons.forEach((button) => button.addEventListener('click', () => filter({ days: state.days === button.dataset.days ? '' : button.dataset.days })));
            onlineButton.addEventListener('click', () => filter({ online: !state.online }));
            $('eventOther').addEventListener('click', function () {
                go(this.dataset.go);
                links.find((link) => link.dataset.view === state.view).focus();
            });
            $('eventReset').addEventListener('click', function () { filter({ q: '', days: '', online: false }); input.focus(); });

            readUrl();
            render();

            // Add, edit, duplicate, announce and delete all happen in the calendar component's form
            document.addEventListener('click', function (e) {
                const button = e.target.closest('[data-event-action]');
                if (!button) return;
                const event = button.closest('[data-event]');
                window.pendingEventAction = { action: button.dataset.eventAction, event: event && JSON.parse(event.dataset.event) };
                window.dispatchEvent(new CustomEvent('event-action', { detail: window.pendingEventAction }));
            });
            window.addEventListener('events-changed', function (e) {
                if (e.detail.type === 'deleted') {
                    cards.filter((card) => card.id === e.detail.id).forEach((card) => {
                        card.el.remove();
                        cards.splice(cards.indexOf(card), 1);
                    });
                    render();
                } else if (state.view === 'calendar') {
                    outdated = true; // the calendar is up to date; the lists reload when opened
                } else {
                    location.reload();
                }
            });
        });
    </script>
</x-frontend.layout>
