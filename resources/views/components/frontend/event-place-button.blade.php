{{-- The one button that gets you there: Zoom, the map, or a map search for a typed address --}}
@props(['show', 'primary' => false])
@php
    [$url, $icon, $label] = match (true) {
        $show->place['type'] === 'zoom' => [$show->place['url'], 'bi-camera-video-fill', 'join'],
        $show->place['type'] === 'map' => [$show->place['url'], 'bi-geo-alt-fill', 'map'],
        $show->place['is_link'] => [$show->place['url'], 'bi-box-arrow-up-right', 'link'],
        $show->place['type'] === 'text' && ! $show->isOnline => ['https://www.google.com/maps/search/?api=1&query='.urlencode($show->event->location), 'bi-search', 'find_on_map'],
        default => [null, null, null],
    };
@endphp
@if($url)
    <a class="ev-btn {{ $primary && $show->place['is_link'] ? '' : 'ev-btn-quiet' }}" href="{{ $url }}" target="_blank" rel="noopener noreferrer"><i class="bi {{ $icon }}" aria-hidden="true"></i>{{ __("messages.events_{$label}") }}<span class="visually-hidden">: {{ $show->event->title }}</span></a>
@endif
