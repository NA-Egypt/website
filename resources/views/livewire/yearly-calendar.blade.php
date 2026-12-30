@php
    $canCreateEvent = auth()->check() && \App\Services\AccessRules::allows(auth()->user(), 'write events');
    $canManageAllEvents = auth()->check() && \App\Services\AccessRules::allows(auth()->user(), 'manage all events');
@endphp

<div>
    <x-backhead>{{ __('messages.Yearly Calendar') }}</x-backhead>

    <div class="glass-card p-4 my-4" wire:ignore>
        <div
            data-vue-app="EventsCalendar"
            data-fetch-url="{{ route('web-calendar-events.index') }}"
            data-store-url="{{ route('web-calendar-events.store') }}"
            data-locale="{{ app()->getLocale() }}"
            data-with-list
            data-organizer-groups='@json($organizerGroups ?? [])'
            data-default-organizer="{{ $defaultOrganizer ?? '' }}"
            @if($canCreateEvent) data-can-create @endif
            @if($canManageAllEvents) data-can-manage @endif
            @if(auth()->check()) data-user-id="{{ auth()->id() }}" @endif
            class="w-100"
        ></div>
    </div>
</div>
