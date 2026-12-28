{{-- One event on its next date, linking to its page. A series is one card; `nextUp` is the highlighted first activity. --}}
@props(['event', 'canEdit' => false, 'nextUp' => false])
@php
    $show = new App\Support\EventPresenter($event);
    $repeat = $event->repeat_label;
    $isNow = $event->start->isPast();
    $searchText = implode(' ', array_filter([$event->title, $event->description, $event->organizer, $show->placeText(), $repeat, $show->date()]));
@endphp
<article {{ $attributes->class(['ev-card', 'is-'.$show->kind(), 'ev-next' => $nextUp, 'can-edit' => $canEdit]) }}
    data-search="{{ $searchText }}" data-id="{{ $event->id }}" data-days-away="{{ $show->daysAway() }}" @if($show->isOnline) data-is-online @endif>
    <div class="ev-date" aria-hidden="true">
        {{ $event->start->translatedFormat('l') }}
        <b>{{ $event->start->day }}</b>
        {{ $event->start->translatedFormat('F') }}
    </div>

    <div class="ev-main">
        @if($nextUp)
            <span class="ev-flag">{{ $isNow ? '' : __('messages.events_next_up').' · ' }}{{ $show->countdown() }}</span>
        @endif
        <h3><a href="{{ $show->url() }}"><bdi>{{ $event->title }}</bdi></a></h3>
        <p class="ev-when">
            <span class="visually-hidden">{{ $repeat ? __('messages.events_next_date').': ' : '' }}{{ $show->date() }}،</span>
            {{ $show->time() }}
            @if(! $nextUp && ($isNow || $show->daysAway() < 7))
                <span>· {{ $show->countdown() }}</span>
            @endif
        </p>
        @if($repeat)
            <p class="ev-line"><i class="bi bi-arrow-repeat ev-i-repeat" aria-hidden="true"></i><span>{{ $repeat }}</span></p>
        @endif
        <p class="ev-line"><i class="bi {{ $show->isOnline ? 'bi-camera-video ev-i-online' : 'bi-geo-alt ev-i-place' }}" aria-hidden="true"></i><span><bdi>{{ $show->placeText() }}</bdi></span></p>
        @if($event->organizer)
            <p class="ev-line"><i class="bi bi-people ev-i-who" aria-hidden="true"></i><span><bdi>{{ $event->organizer }}</bdi></span></p>
        @endif
        @if($event->description)
            <p class="ev-line"><i class="bi bi-info-circle" aria-hidden="true"></i><span class="ev-clamp"><bdi>{{ $event->description }}</bdi></span></p>
        @endif

        <div class="ev-actions">
            <x-frontend.event-place-button :show="$show" :primary="$nextUp" />
            @if($nextUp)
                <x-frontend.event-share :show="$show" />
            @endif
        </div>
    </div>

    @if($canEdit)
        <div class="dropdown ev-menu" data-event="{{ json_encode(App\Http\Resources\CalendarEventResource::make($event)->resolve()) }}">
            <button type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('messages.events_actions_for', ['title' => $event->title]) }}"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><button type="button" class="dropdown-item" data-event-action="edit"><i class="bi bi-pencil me-2" aria-hidden="true"></i>{{ __('messages.Edit') }}</button></li>
                <li><button type="button" class="dropdown-item" data-event-action="copy"><i class="bi bi-copy me-2" aria-hidden="true"></i>{{ __('messages.events_duplicate') }}</button></li>
                <li><button type="button" class="dropdown-item" data-event-action="announce"><i class="bi bi-whatsapp me-2" aria-hidden="true"></i>{{ __('messages.events_copy_announcement') }}</button></li>
                <li><button type="button" class="dropdown-item text-danger" data-event-action="delete"><i class="bi bi-trash me-2" aria-hidden="true"></i>{{ __('messages.Delete') }}</button></li>
            </ul>
        </div>
    @endif
</article>
