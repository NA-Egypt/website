@php
    $isActivity = $event->isActivity();
    $repeat = $event->repeat_label;
    $over = $show->isOver();
    $undated = route('frontend.events.show', $event->id);

    // Links people paste into the description become clickable; everything else stays text
    $text = preg_replace(
        '~https?://(?:(?!&quot;|&\#0?39;|&lt;|&gt;)[^\s<])+~u',
        '<a href="$0" target="_blank" rel="noopener noreferrer">$0</a>',
        e((string) $event->description)
    );

    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'Event',
        'name' => $event->title,
        'description' => $show->summary(),
        'startDate' => $event->start->toIso8601String(),
        'endDate' => $event->end->toIso8601String(),
        'eventStatus' => 'https://schema.org/EventScheduled',
        'eventAttendanceMode' => 'https://schema.org/'.($show->isOnline ? 'OnlineEventAttendanceMode' : 'OfflineEventAttendanceMode'),
        'location' => $show->isOnline
            ? ['@type' => 'VirtualLocation', 'url' => $undated]
            : ['@type' => 'Place', 'name' => $show->placeText(), 'address' => $show->place['type'] === 'text' ? $event->location : 'Egypt'],
        'organizer' => ['@type' => 'Organization', 'name' => $event->organizer ?: 'NA Egypt', 'url' => url('/')],
        'url' => $undated,
    ];
@endphp
{{-- Service meetings are for members who have the link, so search engines only list activities --}}
<x-frontend.layout :title="$event->title" :description="$show->summary()" :canonical="$undated" :robots="$isActivity ? 'index, follow' : 'noindex, follow'">
    <x-frontend.event-styles />

    <div class="container my-3 my-md-4 ev-page">
        <div class="ev-side">
            <a class="ev-back" href="{{ route('frontend.events', $isActivity ? [] : ['view' => 'meetings']) }}">
                <i class="bi {{ app()->getLocale() === 'ar' ? 'bi-arrow-right' : 'bi-arrow-left' }}" aria-hidden="true"></i>{{ __('messages.events_all') }}
            </a>
        </div>

        <article class="ev-sheet is-{{ $show->kind() }}">
            <div><span class="ev-flag {{ $over ? 'is-over' : '' }}">{{ $show->countdown() }}</span> <span class="ev-kind">{{ __('messages.events_kind_'.$show->kind()) }}</span></div>
            <h1><bdi>{{ $event->title }}</bdi></h1>

            <dl class="ev-facts">
                <div>
                    <i class="bi bi-calendar-event ev-i-when" aria-hidden="true"></i>
                    <div>
                        <dt>{{ __('messages.events_when') }}</dt>
                        <dd>{{ $show->date() }}<small>{{ $show->time() }}{{ $show->isOnline ? ' · '.__('messages.events_egypt_time') : '' }}</small></dd>
                    </div>
                </div>
                @if($repeat)
                    <div>
                        <i class="bi bi-arrow-repeat ev-i-repeat" aria-hidden="true"></i>
                        <div><dt>{{ __('messages.events_repeats') }}</dt><dd>{{ $repeat }}</dd></div>
                    </div>
                @endif
                <div>
                    <i class="bi {{ $show->isOnline ? 'bi-camera-video ev-i-online' : 'bi-geo-alt ev-i-place' }}" aria-hidden="true"></i>
                    <div><dt>{{ __('messages.events_where') }}</dt><dd><bdi>{{ $show->placeText() }}</bdi></dd></div>
                </div>
                @if($event->organizer)
                    <div>
                        <i class="bi bi-people ev-i-who" aria-hidden="true"></i>
                        <div><dt>{{ __('messages.events_who') }}</dt><dd><bdi>{{ $event->organizer }}</bdi></dd></div>
                    </div>
                @endif
            </dl>

            <div class="ev-actions">
                @if(! $over)
                    <x-frontend.event-place-button :show="$show" primary />
                @elseif($otherDates->isNotEmpty())
                    @php($next = new App\Support\EventPresenter($otherDates->first()))
                    <a class="ev-btn" href="{{ $next->url() }}">{{ __('messages.events_see_next', ['date' => $next->date()]) }}</a>
                @else
                    <a class="ev-btn" href="{{ route('frontend.events') }}">{{ __('messages.events_see_all_upcoming') }}</a>
                @endif
                <x-frontend.event-share :show="$show" />
            </div>

            @if($event->description)
                <div class="ev-text" dir="auto">{!! $text !!}</div>
            @endif
        </article>

        @if($isActivity)
            <x-frontend.event-follow />
        @endif

        @if($otherDates->isNotEmpty())
            <section class="ev-later">
                <h2>{{ __('messages.events_other_dates') }}</h2>
                <ul class="ev-dates">
                    @foreach($otherDates as $other)
                        @php($otherShow = new App\Support\EventPresenter($other))
                        <li><a class="ev-btn ev-btn-quiet" href="{{ $otherShow->url() }}">{{ $otherShow->date() }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @if($isActivity)
        <script type="application/ld+json">{!! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    @endif
</x-frontend.layout>
