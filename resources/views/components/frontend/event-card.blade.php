{{-- One event on its next date, linking to its page. A series is one card; `nextUp` is the highlighted first activity. --}}
@props(['event', 'canEdit' => false, 'nextUp' => false])
@php
    $show = new App\Support\EventPresenter($event);
    $repeat = $event->repeat_label;
    $isNow = $event->start->isPast();
    $searchText = implode(' ', array_filter([$event->title, $event->description, $event->organizer, $show->placeText(), $repeat, $show->date()]));
@endphp
<article {{ $attributes->class(['ev-card', 'ev-next' => $nextUp, 'can-edit' => $canEdit]) }}
    data-search="{{ $searchText }}" data-days-away="{{ $show->daysAway() }}" @if($show->isOnline) data-is-online @endif>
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
            <p class="ev-line"><i class="bi bi-arrow-repeat" aria-hidden="true"></i><span>{{ $repeat }}</span></p>
        @endif
        <p class="ev-line"><i class="bi {{ $show->isOnline ? 'bi-camera-video' : 'bi-geo-alt' }}" aria-hidden="true"></i><span><bdi>{{ $show->placeText() }}</bdi></span></p>
        @if($event->organizer)
            <p class="ev-line"><i class="bi bi-people" aria-hidden="true"></i><span><bdi>{{ $event->organizer }}</bdi></span></p>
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
        <div class="dropdown ev-menu">
            <button type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('messages.events_actions_for', ['title' => $event->title]) }}"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li>
                    <button type="button" class="dropdown-item" onclick="editEventInBlade({{ json_encode(array_merge($event->toArray(), [
                        'series_start' => $event->getOriginal('start')->toIso8601String(),
                        'series_end' => $event->getOriginal('end')->toIso8601String(),
                    ])) }})"><i class="bi bi-pencil me-2" aria-hidden="true"></i>{{ __('messages.Edit') }}</button>
                </li>
                <li>
                    <button type="button" class="dropdown-item text-danger" onclick="deleteEventInBlade({{ $event->id }})"><i class="bi bi-trash me-2" aria-hidden="true"></i>{{ __('messages.Delete') }}</button>
                </li>
            </ul>
        </div>
    @endif
</article>
