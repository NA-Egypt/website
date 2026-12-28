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
                <button type="button" class="btn btn-primary rounded-pill px-4 fw-semibold ev-add" data-bs-toggle="modal" data-bs-target="#createEventModal">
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
            @else
                <x-frontend.event-card :event="$activities->first()" :can-edit="$canManageAllEvents || ($canCreateEvent && (int) $activities->first()->user_id === (int) auth()->id())" next-up />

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

    {{-- Create Event Modal --}}
    @if($canCreateEvent)
        <div class="modal fade" id="createEventModal" tabindex="-1" aria-labelledby="createEventModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
                    <form id="createEventForm" onsubmit="handleCreateEventSubmit(event)">
                        @csrf
                        <div class="modal-header border-bottom bg-light px-4 py-3">
                            <h5 class="modal-title fw-bold d-flex align-items-center gap-2" id="createEventModalLabel">
                                <i class="bi bi-calendar-plus text-primary"></i>
                                <span>{{ __('messages.add_new_event') ?? 'Add New Event' }}</span>
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Event Title') ?? 'Event Title' }} <span class="text-danger">*</span></label>
                                    <input type="text" name="title" required class="form-control rounded-pill border-secondary-subtle px-3" placeholder="{{ __('messages.Event Title') ?? 'e.g. Annual Convention / Committee Meeting' }}">
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Start Date & Time') ?? 'Start Date & Time' }} <span class="text-danger">*</span></label>
                                    <input type="datetime-local" name="start" required class="form-control rounded-pill border-secondary-subtle px-3">
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.End Date & Time') ?? 'End Date & Time' }} <span class="text-danger">*</span></label>
                                    <input type="datetime-local" name="end" required class="form-control rounded-pill border-secondary-subtle px-3">
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Organizer') ?? 'Organizer' }} <span class="text-danger">*</span></label>
                                    <div class="position-relative organizer-combobox-wrap" id="createOrganizerCombobox">
                                        <input type="hidden" name="organizer" id="createEventOrganizer" value="{{ $defaultOrganizer ?? '' }}" required>
                                        <button type="button" class="form-select rounded-pill border-secondary-subtle px-3 text-start d-flex align-items-center justify-content-between organizer-combobox-btn" onclick="toggleBladeOrganizerDropdown('create')">
                                            <span id="createOrganizerLabel" class="text-truncate {{ empty($defaultOrganizer) ? 'text-muted' : 'text-dark' }}">
                                                {{ !empty($defaultOrganizer) ? $defaultOrganizer : __('messages.select_organizer') }}
                                            </span>
                                        </button>
                                        <div id="createOrganizerMenu" class="organizer-combobox-menu shadow-lg rounded-4 border bg-white d-none position-absolute w-100 mt-1" style="z-index: 1060; max-height: 280px; overflow: hidden; display: flex; flex-direction: column;">
                                            <div class="p-2 border-bottom bg-light">
                                                <input type="text" id="createOrganizerSearch" class="form-control form-control-sm rounded-pill px-3" placeholder="{{ __('messages.search_organizer') }}" oninput="filterBladeOrganizerOptions('create', this.value)">
                                            </div>
                                            <div class="overflow-y-auto p-1" style="max-height: 220px;" id="createOrganizerList">
                                                @foreach(($organizerGroups ?? []) as $group)
                                                    @if(!empty($group['options']))
                                                        <div class="organizer-group-block" data-group-key="{{ $group['key'] }}">
                                                            <div class="px-3 py-1 small fw-bold text-uppercase" style="color: #00698f; background: #f0f9ff; font-size: 0.72rem;">
                                                                {{ $group['label'] }}
                                                            </div>
                                                            @foreach($group['options'] as $opt)
                                                                <button type="button"
                                                                    class="dropdown-item rounded-2 py-1.5 px-3 small d-flex flex-column text-start organizer-opt-item {{ ($defaultOrganizer ?? '') === $opt['value'] ? 'active' : '' }}"
                                                                    data-value="{{ $opt['value'] }}"
                                                                    data-ar="{{ $opt['ar_name'] }}"
                                                                    data-en="{{ $opt['en_name'] }}"
                                                                    data-search="{{ $opt['search_text'] }}"
                                                                    onclick="selectBladeOrganizer('create', this.getAttribute('data-value'))">
                                                                    <span class="fw-semibold">{{ $opt['label'] }}</span>
                                                                    @if(!empty($opt['secondary']))
                                                                        <span class="text-muted" style="font-size: 0.72rem;">{{ $opt['secondary'] }}</span>
                                                                    @endif
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Location') ?? 'Location' }}</label>
                                    <input type="text" name="location" class="form-control rounded-pill border-secondary-subtle px-3" placeholder="{{ __('messages.Location') ?? 'e.g. Community Center / Online Zoom' }}">
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Recurrence') ?? 'Recurrence' }}</label>
                                    <select name="recurrence" class="form-select rounded-pill border-secondary-subtle px-3">
                                        <option value="once">{{ __('messages.Once') ?? 'Once' }}</option>
                                        <option value="weekly">{{ __('messages.Weekly') ?? 'Weekly' }}</option>
                                        <option value="monthly">{{ __('messages.Monthly (Same Date)') ?? 'Monthly' }}</option>
                                        <option value="every_two_months">{{ __('messages.Every Two Months') ?? 'Every Two Months' }}</option>
                                        <option value="1st">{{ __('messages.1st') }}</option>
                                        <option value="2nd">{{ __('messages.2nd') }}</option>
                                        <option value="3rd">{{ __('messages.3rd') }}</option>
                                        <option value="4th">{{ __('messages.4th') }}</option>
                                        <option value="last">{{ __('messages.last') }}</option>
                                    </select>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Color Tag') ?? 'Color Tag' }}</label>
                                    <div class="d-flex align-items-center gap-2">
                                        <input type="color" name="color" value="#00698f" class="form-control form-control-color rounded-circle border-0 p-0" style="width: 42px; height: 42px; cursor: pointer;">
                                        <span class="text-secondary small">{{ __('messages.pick_event_color') ?? 'Pick color for calendar marker' }}</span>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Description') ?? 'Description' }}</label>
                                    <textarea name="description" rows="3" class="form-control rounded-4 border-secondary-subtle p-3" placeholder="{{ __('messages.Event description and details...') ?? 'Event description...' }}"></textarea>
                                </div>

                                <div class="col-12">
                                    <div class="form-check form-switch mt-1">
                                        <input class="form-check-input" type="checkbox" role="switch" name="is_featured" id="createIsFeatured" value="1">
                                        <label class="form-check-label fw-semibold text-dark" for="createIsFeatured">
                                            ⭐ {{ __('messages.Highlight as Featured Event') ?? 'Highlight as Featured Event' }}
                                        </label>
                                    </div>
                                </div>

                                @if($canManageAllEvents)
                                    <div class="col-12">
                                        <div class="form-check form-switch mt-1 p-2 px-3 rounded-3 bg-light border">
                                            <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" name="is_hero" id="createIsHero" value="1">
                                            <label class="form-check-label fw-semibold text-dark" for="createIsHero">
                                                🏛️ {{ __('messages.display_as_hero_banner') }}
                                            </label>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-between">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">{{ __('messages.Cancel') ?? 'Cancel' }}</button>
                            <button type="submit" id="createEventSubmitBtn" class="btn btn-primary rounded-pill px-4 fw-semibold d-inline-flex align-items-center gap-1">
                                <i class="bi bi-check-lg"></i>
                                <span>{{ __('messages.save_event') ?? 'Save Event' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Edit Event Modal --}}
        <div class="modal fade" id="editEventModal" tabindex="-1" aria-labelledby="editEventModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
                    <form id="editEventForm" onsubmit="handleEditEventSubmit(event)">
                        @csrf
                        <input type="hidden" id="editEventId" name="id">
                        <div class="modal-header border-bottom bg-light px-4 py-3">
                            <h5 class="modal-title fw-bold d-flex align-items-center gap-2" id="editEventModalLabel">
                                <i class="bi bi-pencil-square text-primary"></i>
                                <span>{{ __('messages.edit_event') ?? 'Edit Event' }}</span>
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Event Title') ?? 'Event Title' }} <span class="text-danger">*</span></label>
                                    <input type="text" id="editEventTitle" name="title" required class="form-control rounded-pill border-secondary-subtle px-3">
                                </div>

                                <div class="col-12 d-none" id="editSeriesNote">
                                    <p class="small text-secondary mb-0"><i class="bi bi-arrow-repeat me-1"></i>{{ __('messages.event_series_edit_note') }}</p>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Start Date & Time') ?? 'Start Date & Time' }} <span class="text-danger">*</span></label>
                                    <input type="datetime-local" id="editEventStart" name="start" required class="form-control rounded-pill border-secondary-subtle px-3">
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.End Date & Time') ?? 'End Date & Time' }} <span class="text-danger">*</span></label>
                                    <input type="datetime-local" id="editEventEnd" name="end" required class="form-control rounded-pill border-secondary-subtle px-3">
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Organizer') ?? 'Organizer' }} <span class="text-danger">*</span></label>
                                    <div class="position-relative organizer-combobox-wrap" id="editOrganizerCombobox">
                                        <input type="hidden" id="editEventOrganizer" name="organizer" required>
                                        <button type="button" class="form-select rounded-pill border-secondary-subtle px-3 text-start d-flex align-items-center justify-content-between organizer-combobox-btn" onclick="toggleBladeOrganizerDropdown('edit')">
                                            <span id="editOrganizerLabel" class="text-truncate text-muted">
                                                {{ __('messages.select_organizer') }}
                                            </span>
                                        </button>
                                        <div id="editOrganizerMenu" class="organizer-combobox-menu shadow-lg rounded-4 border bg-white d-none position-absolute w-100 mt-1" style="z-index: 1060; max-height: 280px; overflow: hidden; display: flex; flex-direction: column;">
                                            <div class="p-2 border-bottom bg-light">
                                                <input type="text" id="editOrganizerSearch" class="form-control form-control-sm rounded-pill px-3" placeholder="{{ __('messages.search_organizer') }}" oninput="filterBladeOrganizerOptions('edit', this.value)">
                                            </div>
                                            <div class="overflow-y-auto p-1" style="max-height: 220px;" id="editOrganizerList">
                                                @foreach(($organizerGroups ?? []) as $group)
                                                    @if(!empty($group['options']))
                                                        <div class="organizer-group-block" data-group-key="{{ $group['key'] }}">
                                                            <div class="px-3 py-1 small fw-bold text-uppercase" style="color: #00698f; background: #f0f9ff; font-size: 0.72rem;">
                                                                {{ $group['label'] }}
                                                            </div>
                                                            @foreach($group['options'] as $opt)
                                                                <button type="button"
                                                                    class="dropdown-item rounded-2 py-1.5 px-3 small d-flex flex-column text-start organizer-opt-item"
                                                                    data-value="{{ $opt['value'] }}"
                                                                    data-ar="{{ $opt['ar_name'] }}"
                                                                    data-en="{{ $opt['en_name'] }}"
                                                                    data-search="{{ $opt['search_text'] }}"
                                                                    onclick="selectBladeOrganizer('edit', this.getAttribute('data-value'))">
                                                                    <span class="fw-semibold">{{ $opt['label'] }}</span>
                                                                    @if(!empty($opt['secondary']))
                                                                        <span class="text-muted" style="font-size: 0.72rem;">{{ $opt['secondary'] }}</span>
                                                                    @endif
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Location') ?? 'Location' }}</label>
                                    <input type="text" id="editEventLocation" name="location" class="form-control rounded-pill border-secondary-subtle px-3">
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Recurrence') ?? 'Recurrence' }}</label>
                                    <select id="editEventRecurrence" name="recurrence" class="form-select rounded-pill border-secondary-subtle px-3">
                                        <option value="once">{{ __('messages.Once') ?? 'Once' }}</option>
                                        <option value="weekly">{{ __('messages.Weekly') ?? 'Weekly' }}</option>
                                        <option value="monthly">{{ __('messages.Monthly (Same Date)') ?? 'Monthly' }}</option>
                                        <option value="every_two_months">{{ __('messages.Every Two Months') ?? 'Every Two Months' }}</option>
                                        <option value="1st">{{ __('messages.1st') }}</option>
                                        <option value="2nd">{{ __('messages.2nd') }}</option>
                                        <option value="3rd">{{ __('messages.3rd') }}</option>
                                        <option value="4th">{{ __('messages.4th') }}</option>
                                        <option value="last">{{ __('messages.last') }}</option>
                                    </select>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Color Tag') ?? 'Color Tag' }}</label>
                                    <div class="d-flex align-items-center gap-2">
                                        <input type="color" id="editEventColor" name="color" value="#00698f" class="form-control form-control-color rounded-circle border-0 p-0" style="width: 42px; height: 42px; cursor: pointer;">
                                        <span class="text-secondary small">{{ __('messages.pick_event_color') ?? 'Pick color for calendar marker' }}</span>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label class="form-label fw-semibold small text-dark">{{ __('messages.Description') ?? 'Description' }}</label>
                                    <textarea id="editEventDescription" name="description" rows="3" class="form-control rounded-4 border-secondary-subtle p-3"></textarea>
                                </div>

                                <div class="col-12">
                                    <div class="form-check form-switch mt-1">
                                        <input class="form-check-input" type="checkbox" role="switch" name="is_featured" id="editIsFeatured" value="1">
                                        <label class="form-check-label fw-semibold text-dark" for="editIsFeatured">
                                            ⭐ {{ __('messages.Highlight as Featured Event') ?? 'Highlight as Featured Event' }}
                                        </label>
                                    </div>
                                </div>

                                @if($canManageAllEvents)
                                    <div class="col-12">
                                        <div class="form-check form-switch mt-1 p-2 px-3 rounded-3 bg-light border">
                                            <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" name="is_hero" id="editIsHero" value="1">
                                            <label class="form-check-label fw-semibold text-dark" for="editIsHero">
                                                🏛️ {{ __('messages.display_as_hero_banner') }}
                                            </label>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-between">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">{{ __('messages.Cancel') ?? 'Cancel' }}</button>
                            <button type="submit" id="editEventSubmitBtn" class="btn btn-primary rounded-pill px-4 fw-semibold d-inline-flex align-items-center gap-1">
                                <i class="bi bi-check-lg"></i>
                                <span>{{ __('messages.update_event') ?? 'Update Event' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <style>
        .ev-page { width: 100%; max-width: 860px; text-align: start; }
        .ev-page > * { width: 100%; }
        .ev-page [hidden] { display: none !important; }
        .ev-page h2 { text-align: start; font-size: 1.05rem; font-weight: 700; color: #1f2937; margin: 0; }
        .ev-page :is(a, button, input, summary):focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }

        .ev-top { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 12px; }
        .ev-views { display: flex; flex: 1 1 320px; gap: 4px; padding: 4px; border-radius: 14px; background: #e8eef2; }
        .ev-views a { flex: 1 1 auto; display: flex; align-items: center; justify-content: center; gap: 6px; min-height: 44px; padding: 4px 8px; border-radius: 11px; color: #334155; font-weight: 600; font-size: .95rem; text-decoration: none; text-align: center; line-height: 1.2; }
        .ev-views a:hover { background: #f8fafc; }
        .ev-views a[aria-current] { background: #00698f; color: #fff; }
        .ev-count { font-size: .8rem; padding: 0 7px; border-radius: 999px; background: rgba(15, 23, 42, .1); }
        .ev-views a[aria-current] .ev-count { background: rgba(255, 255, 255, .22); }
        .ev-add { min-height: 44px; }

        .ev-tools { margin-bottom: 14px; }
        .ev-search { display: flex; align-items: center; gap: 10px; min-height: 46px; padding-inline: 14px 4px; border: 1px solid #cbd5e1; border-radius: 14px; background: #fff; color: #00698f; }
        .ev-search:focus-within { border-color: #00698f; box-shadow: 0 0 0 3px rgba(0, 105, 143, .15); }
        .ev-search input { flex: 1; min-width: 0; height: 44px; border: 0; outline: 0 !important; background: none; color: #1f2937; font-size: 1rem; }
        .ev-search input::placeholder { color: #64748b; opacity: 1; }
        .ev-search input::-webkit-search-cancel-button { display: none; }
        .ev-search button { width: 44px; height: 44px; border: 0; border-radius: 11px; background: none; color: #475569; }
        .ev-filters { display: flex; flex-wrap: wrap; gap: 0 8px; margin-top: 4px; }
        .ev-filters button { position: relative; min-height: 44px; padding: 0 14px; border: 0; background: none; color: #334155; font-size: .9rem; font-weight: 600; isolation: isolate; }
        .ev-filters button::before { content: ""; position: absolute; inset: 5px 0; z-index: -1; border: 1px solid #cbd5e1; border-radius: 999px; background: #fff; }
        .ev-filters button[aria-pressed="true"] { color: #fff; }
        .ev-filters button[aria-pressed="true"]::before { background: #00698f; border-color: #00698f; }

        .ev-intro { color: #475569; font-size: .95rem; margin-bottom: 12px; }
        .ev-month h2 { margin: 22px 0 10px; color: #00698f; }

        .ev-card { position: relative; display: flex; gap: 14px; margin-bottom: 10px; padding: 14px; border: 1px solid #e2e8f0; border-radius: 16px; background: #fff; text-align: start; }
        .ev-date { flex: 0 0 62px; align-self: flex-start; padding: 6px 2px 8px; border-radius: 12px; background: #e6f2f6; color: #00526f; text-align: center; font-size: .8rem; font-weight: 600; line-height: 1.3; }
        .ev-date b { display: block; font-size: 1.5rem; line-height: 1.15; }
        .ev-main { flex: 1; min-width: 0; }
        .ev-card h3 { margin: 0 0 4px; font-size: 1.05rem; font-weight: 700; line-height: 1.45; color: #1f2937; overflow-wrap: anywhere; }
        .ev-card.can-edit h3 { padding-inline-end: 36px; }
        .ev-when { margin: 0 0 6px; font-weight: 700; color: #00698f; font-size: .92rem; }
        .ev-line { display: flex; gap: 8px; margin: 0 0 3px; color: #475569; font-size: .92rem; line-height: 1.5; overflow-wrap: anywhere; }
        .ev-line > span { min-width: 0; }
        .ev-line i { color: #00698f; }
        .ev-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .ev-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; padding: 6px 18px; border: 1px solid #00698f; border-radius: 12px; background: #00698f; color: #fff; font-weight: 700; font-size: .92rem; text-decoration: none; }
        .ev-btn:hover { background: #005473; color: #fff; }
        .ev-btn-quiet { background: #fff; color: #00698f; border-color: #b6d3de; }
        .ev-btn-quiet:hover { background: #f0f9ff; color: #005473; }
        .ev-more summary { display: inline-flex; align-items: center; min-height: 44px; color: #00698f; font-weight: 600; font-size: .92rem; cursor: pointer; }
        .ev-more p { margin: 0; color: #334155; white-space: pre-line; overflow-wrap: anywhere; }
        .ev-menu { position: absolute; top: 6px; inset-inline-end: 6px; }
        .ev-menu > button { width: 44px; height: 44px; border: 0; border-radius: 12px; background: none; color: #475569; }

        .ev-next { border: 0; background: linear-gradient(135deg, #00698f, #004b66); }
        .ev-next .ev-date { background: #fff; }
        .ev-next :is(h3, .ev-when, .ev-line, .ev-line i, .ev-more summary, .ev-more p, .ev-menu > button) { color: #fff; }
        .ev-next h3 { font-size: 1.2rem; }
        .ev-next .ev-btn { background: #fff; border-color: #fff; color: #004b66; }
        .ev-next .ev-btn-quiet { background: transparent; border-color: rgba(255, 255, 255, .6); color: #fff; }
        .ev-flag { display: inline-block; margin-bottom: 6px; padding: 2px 12px; border-radius: 999px; background: #fde68a; color: #5b3a00; font-weight: 700; font-size: .85rem; }

        .ev-empty { padding: 36px 20px; border: 1px dashed #cbd5e1; border-radius: 16px; text-align: center; color: #475569; }
        .ev-empty > i { font-size: 2rem; color: #00698f; }
        .ev-empty h2 { margin: 8px 0 12px; text-align: center; }

        @media (max-width: 400px) {
            .ev-views a { font-size: .85rem; padding-inline: 5px; gap: 4px; }
            .ev-count { padding: 0 5px; }
        }
    </style>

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
                panel: el.closest('[data-panel]').dataset.panel,
                text: plain(el.dataset.search),
                days: Number(el.dataset.daysAway),
                online: 'isOnline' in el.dataset,
            }));

            const state = {};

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

            document.addEventListener('click', function(e) {
                ['create', 'edit'].forEach(function(prefix) {
                    var wrap = document.getElementById(prefix + 'OrganizerCombobox');
                    var menu = document.getElementById(prefix + 'OrganizerMenu');
                    if (wrap && menu && !menu.classList.contains('d-none') && !wrap.contains(e.target)) {
                        menu.classList.add('d-none');
                    }
                });
            });
        });

        function toggleBladeOrganizerDropdown(prefix) {
            var menu = document.getElementById(prefix + 'OrganizerMenu');
            var search = document.getElementById(prefix + 'OrganizerSearch');
            if (!menu) return;
            var isHidden = menu.classList.contains('d-none');
            if (isHidden) {
                menu.classList.remove('d-none');
                if (search) {
                    search.value = '';
                    filterBladeOrganizerOptions(prefix, '');
                    setTimeout(function() { search.focus(); }, 30);
                }
            } else {
                menu.classList.add('d-none');
            }
        }

        function selectBladeOrganizer(prefix, val) {
            var input = document.getElementById(prefix + 'EventOrganizer');
            var label = document.getElementById(prefix + 'OrganizerLabel');
            var menu = document.getElementById(prefix + 'OrganizerMenu');
            var list = document.getElementById(prefix + 'OrganizerList');

            if (input) input.value = val || '';
            if (label) {
                label.textContent = val || "{{ __('messages.select_organizer') }}";
                if (val) {
                    label.classList.remove('text-muted');
                    label.classList.add('text-dark');
                } else {
                    label.classList.add('text-muted');
                    label.classList.remove('text-dark');
                }
            }
            if (list) {
                list.querySelectorAll('.organizer-opt-item').forEach(function(btn) {
                    var matches = btn.getAttribute('data-value') === val || btn.getAttribute('data-ar') === val || btn.getAttribute('data-en') === val;
                    btn.classList.toggle('active', Boolean(val && matches));
                });
            }
            if (menu) menu.classList.add('d-none');
        }

        function filterBladeOrganizerOptions(prefix, query) {
            var list = document.getElementById(prefix + 'OrganizerList');
            if (!list) return;
            var q = (query || '').trim().toLowerCase();

            list.querySelectorAll('.organizer-group-block').forEach(function(groupEl) {
                var visibleCount = 0;
                groupEl.querySelectorAll('.organizer-opt-item').forEach(function(optEl) {
                    var haystack = (optEl.getAttribute('data-search') || '') + ' ' + (optEl.getAttribute('data-value') || '').toLowerCase();
                    if (!q || haystack.indexOf(q) !== -1) {
                        optEl.classList.remove('d-none');
                        visibleCount++;
                    } else {
                        optEl.classList.add('d-none');
                    }
                });
                groupEl.classList.toggle('d-none', visibleCount === 0);
            });
        }

        // Event creation submit handler
        async function handleCreateEventSubmit(e) {
            e.preventDefault();
            var form = e.target;
            var formData = new FormData(form);
            if (!formData.get('organizer')) {
                toggleBladeOrganizerDropdown('create');
                return;
            }
            var submitBtn = document.getElementById('createEventSubmitBtn');
            var originalText = submitBtn.innerHTML;

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

            var payload = {
                title: formData.get('title'),
                start: formData.get('start'),
                end: formData.get('end'),
                organizer: formData.get('organizer'),
                location: formData.get('location'),
                recurrence: [formData.get('recurrence') || 'once'],
                color: formData.get('color') || '#00698f',
                description: formData.get('description'),
                is_featured: formData.get('is_featured') === '1',
                is_hero: formData.get('is_hero') === '1'
            };

            try {
                var token = "{{ csrf_token() }}";
                var res = await fetch("{{ route('web-calendar-events.store') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token || ''
                    },
                    body: JSON.stringify(payload)
                });

                if (res.ok) {
                    window.location.reload();
                } else {
                    var data = await res.json();
                    alert(data.message || 'Error creating event');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }
            } catch (err) {
                alert('Connection error');
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        }

        // Event edit helper
        function editEventInBlade(event) {
            var modalEl = document.getElementById('editEventModal');
            if (!modalEl) return;

            document.getElementById('editEventId').value = event.id;
            document.getElementById('editEventTitle').value = event.title || '';

            // The series' own dates, not the clicked occurrence's: saving those would move
            // the whole series. The text is already Cairo time, so cut it rather than
            // convert it to the browser's zone.
            document.getElementById('editEventStart').value = event.series_start.slice(0, 16);
            document.getElementById('editEventEnd').value = event.series_end.slice(0, 16);
            selectBladeOrganizer('edit', event.organizer || "{{ $defaultOrganizer ?? '' }}");
            document.getElementById('editEventLocation').value = event.location || '';
            document.getElementById('editEventColor').value = event.color || '#00698f';
            document.getElementById('editEventDescription').value = event.description || '';
            document.getElementById('editIsFeatured').checked = Boolean(event.is_featured);
            var editIsHeroEl = document.getElementById('editIsHero');
            if (editIsHeroEl) {
                editIsHeroEl.checked = Boolean(event.is_hero);
            }

            if (event.recurrence && Array.isArray(event.recurrence) && event.recurrence.length > 0) {
                document.getElementById('editEventRecurrence').value = event.recurrence[0];
            } else {
                document.getElementById('editEventRecurrence').value = 'once';
            }
            var recurrenceEl = document.getElementById('editEventRecurrence');
            recurrenceEl.dataset.original = recurrenceEl.value;
            var isSeries = Array.isArray(event.recurrence) && event.recurrence.length > 0 && !event.recurrence.includes('once');
            document.getElementById('editSeriesNote').classList.toggle('d-none', !isSeries);

            var bsModal = new bootstrap.Modal(modalEl);
            bsModal.show();
        }

        // Event edit submit handler
        async function handleEditEventSubmit(e) {
            e.preventDefault();
            var form = e.target;
            var formData = new FormData(form);
            if (!formData.get('organizer')) {
                toggleBladeOrganizerDropdown('edit');
                return;
            }
            var eventId = document.getElementById('editEventId').value;
            var submitBtn = document.getElementById('editEventSubmitBtn');
            var originalText = submitBtn.innerHTML;

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Updating...';

            var payload = {
                title: formData.get('title'),
                start: formData.get('start'),
                end: formData.get('end'),
                organizer: formData.get('organizer'),
                location: formData.get('location'),
                recurrence: [formData.get('recurrence') || 'once'],
                color: formData.get('color') || '#00698f',
                description: formData.get('description'),
                is_featured: formData.get('is_featured') === '1',
                is_hero: formData.get('is_hero') === '1'
            };

            // Leave the repeat pattern alone unless it was changed here
            var recurrenceEl = document.getElementById('editEventRecurrence');
            if (recurrenceEl.value === recurrenceEl.dataset.original) {
                delete payload.recurrence;
            }

            try {
                var token = "{{ csrf_token() }}";
                var res = await fetch(`{{ url('/web-calendar-events') }}/${eventId}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token || ''
                    },
                    body: JSON.stringify(payload)
                });

                if (res.ok) {
                    window.location.reload();
                } else {
                    var data = await res.json();
                    alert(data.message || 'Error updating event');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }
            } catch (err) {
                alert('Connection error');
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        }

        // Event delete handler
        async function deleteEventInBlade(eventId) {
            if (!confirm("{{ __('messages.confirm_delete_event') ?? 'Are you sure you want to delete this event?' }}")) return;

            try {
                var token = "{{ csrf_token() }}";
                var res = await fetch(`{{ url('/web-calendar-events') }}/${eventId}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token || ''
                    }
                });

                if (res.ok) {
                    window.location.reload();
                } else {
                    var data = await res.json();
                    alert(data.message || 'Error deleting event');
                }
            } catch (err) {
                alert('Connection error');
            }
        }
    </script>
</x-frontend.layout>
