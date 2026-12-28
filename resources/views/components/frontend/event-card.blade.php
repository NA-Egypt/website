{{-- One event on its next date. A series is one card; `nextUp` is the highlighted first activity. --}}
@props(['event', 'canEdit' => false, 'nextUp' => false])
@php
    $start = $event->start;
    $end = $event->end;
    $place = $event->location_link_info;
    $repeat = $event->repeat_label;
    // Some people type "online on Zoom" instead of the link: still online, and not a place on a map
    $isOnline = $place['type'] === 'zoom'
        || ($place['type'] === 'text' && preg_match('/zoom|online|زو+م|[أا]ونلاين/iu', $event->location));
    $shortText = $event->description && mb_strlen($event->description) <= 100;

    // "2:00 – 9:00 PM"; both halves keep AM/PM when they differ
    $sameHalf = $start->isSameDay($end) && $start->format('A') === $end->format('A');
    $time = $start->translatedFormat($sameHalf ? 'g:i' : 'g:i A').' – '.$end->translatedFormat('g:i A');
    $daysAway = max(0, (int) today()->diffInDays($start->copy()->startOfDay()));
    $soon = $start->isPast() ? __('messages.events_now') : trans_choice('messages.events_countdown', $daysAway);

    $placeText = match ($place['type']) {
        'zoom' => __('messages.events_on_zoom'),
        'map' => __('messages.events_place_on_map'),
        'link' => __('messages.events_place_link'),
        'empty' => __('messages.events_place_tba'),
        default => $event->location,
    };
    $searchText = implode(' ', array_filter([$event->title, $event->description, $event->organizer, $placeText, $repeat, $start->translatedFormat('l j F Y')]));
@endphp
<article {{ $attributes->class(['ev-card', 'ev-next' => $nextUp, 'can-edit' => $canEdit]) }}
    data-search="{{ $searchText }}" data-days-away="{{ $daysAway }}" @if($isOnline) data-is-online @endif>
    <div class="ev-date" aria-hidden="true">
        {{ $start->translatedFormat('l') }}
        <b>{{ $start->day }}</b>
        {{ $start->translatedFormat('F') }}
    </div>

    <div class="ev-main">
        @if($nextUp)
            <span class="ev-flag">{{ $start->isPast() ? $soon : __('messages.events_next_up').' · '.$soon }}</span>
        @endif
        <h3><bdi>{{ $event->title }}</bdi></h3>
        <p class="ev-when">
            <span class="visually-hidden">{{ $repeat ? __('messages.events_next_date').': ' : '' }}{{ $start->translatedFormat('l j F Y') }}،</span>
            {{ $time }}
            @unless($start->isSameDay($end))
                <span>({{ __('messages.events_until', ['date' => $end->translatedFormat('j F')]) }})</span>
            @endunless
            @if(! $nextUp && ($start->isPast() || $daysAway < 7))
                <span>· {{ $soon }}</span>
            @endif
        </p>
        @if($repeat)
            <p class="ev-line"><i class="bi bi-arrow-repeat" aria-hidden="true"></i><span>{{ $repeat }}</span></p>
        @endif
        <p class="ev-line"><i class="bi {{ $isOnline ? 'bi-camera-video' : 'bi-geo-alt' }}" aria-hidden="true"></i><span><bdi>{{ $placeText }}</bdi></span></p>
        @if($event->organizer)
            <p class="ev-line"><i class="bi bi-people" aria-hidden="true"></i><span><bdi>{{ $event->organizer }}</bdi></span></p>
        @endif

        @if($shortText)
            <p class="ev-line"><i class="bi bi-info-circle" aria-hidden="true"></i><span><bdi>{{ $event->description }}</bdi></span></p>
        @elseif($event->description)
            <details class="ev-more">
                <summary>{{ __('messages.events_details') }}</summary>
                <p dir="auto">{{ $event->description }}</p>
            </details>
        @endif

        @if($place['is_link'])
            <div class="ev-actions">
                <a class="ev-btn {{ $nextUp ? '' : 'ev-btn-quiet' }}" href="{{ $place['url'] }}" target="_blank" rel="noopener noreferrer">
                    <i class="bi {{ $place['type'] === 'zoom' ? 'bi-camera-video-fill' : ($place['type'] === 'map' ? 'bi-geo-alt-fill' : 'bi-box-arrow-up-right') }}" aria-hidden="true"></i>
                    {{ __('messages.events_'.($place['type'] === 'zoom' ? 'join' : $place['type'])) }}<span class="visually-hidden">: {{ $event->title }}</span>
                </a>
            </div>
        @elseif($place['type'] === 'text' && ! $isOnline)
            <div class="ev-actions">
                <a class="ev-btn ev-btn-quiet" href="https://www.google.com/maps/search/?api=1&query={{ urlencode($event->location) }}" target="_blank" rel="noopener noreferrer">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    {{ __('messages.events_find_on_map') }}<span class="visually-hidden">: {{ $event->title }}</span>
                </a>
            </div>
        @endif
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
