@props(['meetings', 'isToday' => false, 'first' => false, 'dayKey' => '', 'underDay' => false])
{{-- The cards of one day, grouped by city. --}}
@php
$direction = app()->getLocale() === 'ar' ? 'rtl' : 'ltr';
$nameOf = fn ($item) => $direction === 'rtl' ? $item?->ar_name : $item?->en_name;
$timeOf = fn ($time) => \Carbon\Carbon::parse($time)->format('g:i A');
$now = now();
// Headings follow on from the page title, or from the day's heading when there is one.
[$cityTag, $groupTag] = $underDay ? ['h3', 'h4'] : ['h2', 'h3'];
$optionIcons = [13 => 'fas-wheelchair', 14 => 'fas-parking', 15 => 'fas-smoking', 16 => 'fas-fire'];
$statuses = $isToday
    ? $meetings->mapWithKeys(fn ($m) => [$m->id => \App\Support\MeetingStatus::of($m, $now)])
    : collect();
// Meetings that are over go last in their city; the rest stay in time order.
$meetings = $meetings->sortBy(fn ($m) => $statuses->get($m->id)?->state === 'ended' ? 1 : 0)->values();

// Group meetings by city
$groupedMeetings = $meetings->groupBy(function($meeting) use ($direction) {
    $group = $meeting->groupOrDirect;
    $cityObj = $group?->neighborhood?->city;
    if ($cityObj) {
        return $cityObj->id;
    }
    return 'online';
});

// Build details for each section and sort
$sections = collect();
foreach ($groupedMeetings as $cityId => $cityMeetings) {
    if ($cityId === 'online') {
        $name = __('messages.Online / Other');
        $isCairo = false;
        $isOnline = true;
    } else {
        $firstMeeting = $cityMeetings->first();
        $cityObj = $firstMeeting->groupOrDirect?->neighborhood?->city;
        $name = $direction === 'rtl' ? ($cityObj->ar_name ?? $cityObj->en_name) : ($cityObj->en_name ?? $cityObj->ar_name);
        $enNameLower = strtolower($cityObj->en_name ?? '');
        $arName = $cityObj->ar_name ?? '';
        $isCairo = ($enNameLower === 'cairo' || $arName === 'القاهرة');
        $isOnline = false;
    }

    $sections->push((object)[
        'id' => $cityId,
        'name' => $name,
        'isCairo' => $isCairo,
        'isOnline' => $isOnline,
        'count' => $cityMeetings->count(),
        'meetings' => $cityMeetings,
    ]);
}

// Sort sections: Cairo first, then remaining non-online cities by meeting count descending, then online/other last
$sortedSections = $sections->sort(function($a, $b) {
    if ($a->isCairo) return -1;
    if ($b->isCairo) return 1;
    if ($a->isOnline && !$b->isOnline) return 1;
    if (!$a->isOnline && $b->isOnline) return -1;
    if ($a->count !== $b->count) {
        return $b->count <=> $a->count;
    }
    return strcmp($a->name, $b->name);
});

@endphp
@once
<style>
    [x-cloak] { display: none !important; }
    .mcity { margin-bottom: 28px; }
    .mcity-title { display: flex; align-items: baseline; gap: 8px; margin: 0 0 10px; font-size: 1.15rem; font-weight: 800; color: #004b66; }
    .mcity-title i { color: #00698f; }
    .mcity-title small { font-size: .9rem; font-weight: 600; color: #475569; }
    .mcards { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 12px; }
    .mcard { --mcard-color: #1d4ed8; --mcard-tint: #eff6ff; display: flex; flex-direction: column; gap: 8px; height: 100%; padding: 14px 16px; background: linear-gradient(var(--mcard-tint), #fff 88px); border: 1px solid #cbd5e1; border-inline-start: 5px solid var(--mcard-color); border-radius: 12px; color: #1e293b; overflow-wrap: anywhere; }
    .mcard.is-open { --mcard-color: #be123c; --mcard-tint: #fff1f2; }
    .mcard.is-online { --mcard-color: #047857; --mcard-tint: #ecfdf5; }
    .mcard.is-business { --mcard-color: #854d0e; --mcard-tint: #fefce8; }
    .mcard.is-suspended { border-style: dashed; border-color: #64748b; background: #f8fafc; }
    .mcard:has(.mcard-status.is-ended) { background: #f8fafc; }
    .mcard-when { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 10px; }
    .mcard-time { font-size: 1.1rem; font-weight: 800; color: var(--mcard-color); }
    .mcard-day { font-size: .9rem; font-weight: 700; color: #6d28d9; }
    .mcard-status { padding: 3px 10px; border-radius: 999px; font-size: .85rem; font-weight: 700; }
    .mcard-status.is-now { background: #047857; color: #fff; }
    .mcard-status.is-soon { background: #fef3c7; color: #78350f; }
    .mcard-status.is-ended { background: #e2e8f0; color: #334155; }
    .mcard-notice { margin: 0; padding: 8px 12px; border-radius: 8px; background: #fee2e2; color: #991b1b; font-weight: 700; }
    .mcard-name { margin: 0; font-size: 1.2rem; font-weight: 800; line-height: 1.35; color: #00587a; user-select: none; -webkit-user-select: none; }
    .mcard-address { display: flex; gap: 8px; margin: 0; font-size: .95rem; line-height: 1.55; color: #334155; }
    .mcard-address i { color: #be123c; }
    .mcard-tags { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; font-size: .9rem; }
    .mcard-tag { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 8px; background: #f1f5f9; color: #334155; font-weight: 600; }
    .mcard-tag.is-topic { background: #f3e8ff; color: #6b21a8; }
    .mcard-tag.is-lang { background: #e0f2fe; color: #075985; }
    .mcard-tag.is-option { background: #fef3c7; color: #78350f; }
    .mcard-tag.is-place { background: #d1fae5; color: #065f46; }
    .mcard-tag.is-capacity { background: #e0e7ff; color: #3730a3; }
    .mcard-tag svg { width: 13px; height: 13px; }
    .meeting-type-help-btn { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 10px; border-radius: 8px; border: 1px solid currentColor; background: #fff; font-weight: 700; }
    .meeting-type-help-btn.type-open { background: #fff1f2; color: #be123c; }
    .meeting-type-help-btn.type-closed { background: #eff6ff; color: #1d4ed8; }
    .meeting-type-help-btn svg { width: 15px; height: 15px; }
    .meeting-type-help { flex-basis: 100%; margin: 4px 0; padding: 10px 12px; border-radius: 8px; background: #f1f5f9; line-height: 1.6; }
    .meeting-recurring-subrow { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; padding: 7px 10px; border-radius: 8px; background: #faf5ff; border: 1px solid #e9d5ff; font-size: .88rem; }
    .meeting-recurring-subrow.filter-matched { background: #eef7fa; border: 2px solid #00698f; }
    .meeting-recurring-subrow strong { color: #6d28d9; }
    .mcard-notes { margin: 0; font-size: .9rem; line-height: 1.55; color: #475569; }
    .mcard-actions { display: flex; flex-wrap: wrap; gap: 0 14px; margin-top: auto; padding-top: 4px; }
    .mcard-main { flex: 1 1 55%; min-height: 46px; display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 10px; background: #00698f; color: #fff; font-weight: 700; text-decoration: none; }
    .mcard-main:hover { background: #00506e; color: #fff; }
    .mcard-more { min-height: 44px; display: inline-flex; align-items: center; gap: 6px; padding: 0 2px; border: 0; background: none; color: #00587a; font-weight: 700; font-size: .92rem; text-decoration: none; }
    .mcard-more:hover { color: #00587a; text-decoration: underline; }
    .mcard :is(a, button):focus-visible { outline: 3px solid #00698f; outline-offset: 2px; }
</style>
@endonce

@foreach($sortedSections as $section)
    <section class="mcity" wire:key="city-section-{{ $dayKey }}-{{ $section->id }}">
        <{{ $cityTag }} class="mcity-title">
            <i class="bi {{ $section->isOnline ? 'bi-camera-video-fill' : 'bi-geo-alt-fill' }}" aria-hidden="true"></i>
            <span>{{ $section->name }}</span>
            <small>{{ trans_choice('messages.schedule_count', $section->count) }}</small>
        </{{ $cityTag }}>
        <div class="mcards">
            @foreach($section->meetings as $meeting)
                @php
                    $group = $meeting->groupOrDirect;
                    $isOnline = $meeting->direct_online_group_id !== null || ($group && in_array($group->group_type, ['اونلاين', 'اون لاين', 'online']));
                    $isBusiness = $meeting->topics && $meeting->topics->contains('en_name', 'Group Business Meeting');
                    $isSuspended = $meeting->status === 'suspended';
                    $isWeekly = empty($meeting->recurrence) || in_array('weekly', $meeting->recurrence);
                    $status = $statuses->get($meeting->id);
                    $address = $direction === 'rtl' ? $group?->ar_address : ($group?->en_address ?: $group?->ar_address);
                    $place = collect([$nameOf($group?->neighborhood), $address])->filter()->unique()->implode(__('messages.schedule_comma'));

                    // A link saved without "https://" would open as a page on this site.
                    $link = trim((string) $group?->location);
                    if ($link !== '' && ! preg_match('~^https?://~i', $link)) {
                        $link = str_contains($link, '.') && ! str_contains($link, ' ') && ! str_contains($link, ':') ? 'https://'.$link : '';
                    }
                    $isMapLink = \Illuminate\Support\Str::contains(strtolower($link), ['map', 'goo.gl']);
                    $joinsOnline = $link !== '' && ! $isMapLink && (
                        \Illuminate\Support\Str::contains(strtolower($link), ['zoom', 'meet', 'teams'])
                        || $group instanceof \App\Models\DirectOnlineGroup
                        || ($group->group_type && $group->group_type !== 'فعلي')
                    );

                    $shareGroupName = $direction === 'rtl' ? $group?->ar_name : $group?->en_name;
                    $hasVariations = $meeting->recurring_variations && $meeting->recurring_variations->isNotEmpty();
                    $shareDay = $isWeekly
                        ? ($direction === 'rtl' ? $meeting->day->ar_name : $meeting->day->en_name)
                        : ($meeting->formatted_recurrence . ' - ' . ($direction === 'rtl' ? $meeting->day->ar_name : $meeting->day->en_name));
                    $shareTime = \Carbon\Carbon::parse($meeting->start_time)->format('h:i A') . ' - ' . \Carbon\Carbon::parse($meeting->end_time)->format('h:i A');
                    $shareAddress = $group?->ar_address ? ($direction === 'rtl' ? $group->ar_address : ($group->en_address ?: $group->ar_address)) : null;
                    $shareLocationUrl = $group?->location;

                    $shareRecurringLines = [];
                    if ($hasVariations) {
                        $pStart = \Carbon\Carbon::parse($meeting->start_time)->format('H:i');
                        $pEnd = \Carbon\Carbon::parse($meeting->end_time)->format('H:i');
                        foreach ($meeting->recurring_variations as $variation) {
                            $vStart = \Carbon\Carbon::parse($variation->start_time)->format('H:i');
                            $vEnd = \Carbon\Carbon::parse($variation->end_time)->format('H:i');
                            $vTimeDiff = ($pStart !== $vStart || $pEnd !== $vEnd);
                            $vTimeStr = $vTimeDiff
                                ? (' (' . \Carbon\Carbon::parse($variation->start_time)->format('h:i A') . ' - ' . \Carbon\Carbon::parse($variation->end_time)->format('h:i A') . ')')
                                : '';
                            $vParts = [];
                            if ($variation->type) {
                                $vParts[] = __("messages." . $variation->type);
                            }
                            if ($variation->topics && $variation->topics->count() > 0) {
                                $vTopicNames = $variation->topics->map(function ($t) use ($direction) {
                                    return $direction === 'rtl' ? $t->ar_name : $t->en_name;
                                })->implode($direction === 'rtl' ? '، ' : ', ');
                                if ($vTopicNames) {
                                    $vParts[] = $vTopicNames;
                                }
                            }
                            $vDetails = implode(' - ', $vParts);
                            $shareRecurringLines[] = "🔄 {$variation->formatted_recurrence}{$vTimeStr}" . ($vDetails !== '' ? ": {$vDetails}" : '');
                        }
                    }

                    if ($direction === 'rtl') {
                        $shareText = "اجتماع: {$shareGroupName}\nاليوم: {$shareDay} ({$shareTime})";
                        if (!empty($shareRecurringLines)) {
                            $shareText .= "\n" . implode("\n", $shareRecurringLines);
                        }
                        if ($shareAddress) {
                            $shareText .= "\nالعنوان: {$shareAddress}";
                        }
                        if ($shareLocationUrl) {
                            $shareText .= "\nالموقع: {$shareLocationUrl}";
                        }
                    } else {
                        $shareText = "Meeting: {$shareGroupName}\nDay: {$shareDay} ({$shareTime})";
                        if (!empty($shareRecurringLines)) {
                            $shareText .= "\n" . implode("\n", $shareRecurringLines);
                        }
                        if ($shareAddress) {
                            $shareText .= "\nAddress: {$shareAddress}";
                        }
                        if ($shareLocationUrl) {
                            $shareText .= "\nLocation: {$shareLocationUrl}";
                        }
                    }
                @endphp
                    <div wire:key="meeting-card-{{ $meeting->id }}"
                         @if($first && $loop->parent->first && $loop->first) id="tour-meeting-card" @endif
                         @if(!auth()->check() && $group && $group->phone)
                             data-contact-url="{{ route('meetings.contact', ['meeting' => $meeting->id]) }}"
                         @endif
                         x-data="{
                             revealed: {{ auth()->check() ? 'true' : 'false' }},
                             gsrName: '',
                             gsrPhone: '',
                             loadingContact: false,
                             clicks: 0,
                             timer: null,
                             handleNameClick() {
                                 if (this.revealed || this.loadingContact) return;
                                 this.clicks++;
                                 clearTimeout(this.timer);
                                 if (this.clicks >= 5) {
                                     this.clicks = 0;
                                     this.fetchContact();
                                 } else {
                                     this.timer = setTimeout(() => {
                                         this.clicks = 0;
                                     }, 1000);
                                 }
                             },
                             fetchContact() {
                                 const rootEl = this.$root || (this.$el && this.$el.closest('[data-contact-url]')) || this.$el;
                                 const contactUrl = rootEl?.dataset?.contactUrl;
                                 if (!contactUrl) return;
                                 this.loadingContact = true;
                                 fetch(contactUrl, {
                                     method: 'POST',
                                     headers: {
                                         'Content-Type': 'application/json',
                                         'Accept': 'application/json',
                                         'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                         'X-Requested-With': 'XMLHttpRequest'
                                     }
                                 })
                                 .then(r => r.ok ? r.json() : Promise.reject())
                                 .then(data => {
                                     if (data && data.phone) {
                                         this.gsrName = data.gsr_name || '';
                                         this.gsrPhone = data.phone || '';
                                         this.revealed = true;
                                     }
                                 })
                                 .catch(() => {})
                                 .finally(() => {
                                     this.loadingContact = false;
                                 });
                             }
                         }">
                        <article class="mcard {{ $isBusiness ? 'is-business' : ($isOnline ? 'is-online' : ($meeting->type === 'open' ? 'is-open' : 'is-closed')) }} {{ $isSuspended ? 'is-suspended' : '' }}">
                        <div class="mcard-when">
                            <span class="mcard-time" dir="ltr">{{ $timeOf($meeting->start_time) }} - {{ $timeOf($meeting->end_time) }}</span>
                            @if($status)
                                <span class="mcard-status is-{{ $status->state }}" data-status data-start="{{ $status->start }}" data-end="{{ $status->end }}" @if($status->state === 'later') hidden @endif>{{ $status->label() }}</span>
                            @endif
                            {{-- The day itself is already in the heading or the chosen day button. --}}
                            @unless($isWeekly)
                                <span class="mcard-day">{{ $meeting->formatted_recurrence }}</span>
                            @endunless
                        </div>

                        @if($isSuspended)
                            <p class="mcard-notice"><i class="bi bi-pause-circle-fill" aria-hidden="true"></i> {{ __('messages.meeting_suspended_notice') }}</p>
                        @endif

                        <{{ $groupTag }} class="mcard-name" @click="handleNameClick()">{{ $nameOf($group) }}</{{ $groupTag }}>

                        @if($place !== '')
                            <p class="mcard-address"><i class="bi {{ $isOnline ? 'bi-info-circle' : 'bi-geo-alt-fill' }}" aria-hidden="true"></i><span>{{ $place }}</span></p>
                        @endif

                        <div class="mcard-tags" x-data="{ showTypeHelp: false }">
                            {{-- Business meetings are for group members, so the recovery-meeting explanation doesn't apply. --}}
                            @if($meeting->type && $isBusiness)
                                <span class="mcard-tag"><x-fas-door-closed aria-hidden="true"/>{{ __('messages.'.$meeting->type) }}</span>
                            @elseif($meeting->type)
                                <button type="button"
                                        class="meeting-type-help-btn {{ $meeting->type === 'open' ? 'type-open' : 'type-closed' }}"
                                        @click="showTypeHelp = !showTypeHelp"
                                        :aria-expanded="showTypeHelp.toString()"
                                        aria-expanded="false"
                                        aria-controls="meeting-type-help-{{ $meeting->id }}">
                                    @if($meeting->type === 'open')
                                        <x-fas-door-open aria-hidden="true"/>
                                    @else
                                        <x-fas-door-closed aria-hidden="true"/>
                                    @endif
                                    <span>{{ __('messages.'.$meeting->type) }}</span>
                                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                                </button>
                            @endif
                            @if($isOnline)
                                <span class="mcard-tag is-place"><i class="bi bi-camera-video" aria-hidden="true"></i>{{ __('messages.schedule_online') }}</span>
                            @endif
                            @foreach($meeting->topics as $topic)
                                <span class="mcard-tag is-topic"><x-fas-book-open aria-hidden="true"/>{{ $nameOf($topic) }}</span>
                            @endforeach
                            @if($meeting->lang)
                                <span class="mcard-tag is-lang"><x-fas-language aria-hidden="true"/>{{ __('messages.'.$meeting->lang) }}</span>
                            @endif
                            @if($group?->capacity)
                                <span class="mcard-tag is-capacity"><x-fas-users aria-hidden="true"/><span class="visually-hidden">{{ __('messages.schedule_capacity') }}</span>{{ $group->capacity }}</span>
                            @endif
                            @foreach($meeting->options as $option)
                                <span class="mcard-tag is-option">@isset($optionIcons[$option->id])@svg($optionIcons[$option->id], ['aria-hidden' => 'true'])@endisset{{ $nameOf($option) }}</span>
                            @endforeach
                            @if($meeting->type && ! $isBusiness)
                                <p id="meeting-type-help-{{ $meeting->id }}" class="meeting-type-help" x-show="showTypeHelp" x-cloak>
                                    {{ __('messages.'.($meeting->type === 'open' ? 'open' : 'closed').'_meeting_explanation') }}
                                </p>
                            @endif
                        </div>

                        {{-- Weeks of the month when this group's meeting is different. --}}
                        @foreach($meeting->recurring_variations ?? [] as $variation)
                            @php
                                $clock = fn ($m) => [substr($m->start_time, 0, 5), substr($m->end_time, 0, 5)];
                                $variationDetails = collect([$variation->type ? __('messages.'.$variation->type) : null])
                                    ->merge($variation->topics->map($nameOf))->filter()->implode(' · ');
                            @endphp
                            <div class="meeting-recurring-subrow {{ !empty($variation->is_filter_match) ? 'filter-matched' : '' }}">
                                <strong>{{ $variation->formatted_recurrence }}:</strong>
                                @if($clock($variation) !== $clock($meeting))
                                    <span dir="ltr">{{ $timeOf($variation->start_time) }} - {{ $timeOf($variation->end_time) }}</span>
                                @endif
                                <span>{{ $variationDetails }}</span>
                            </div>
                        @endforeach

                        @if($meeting->notes)
                            <p class="mcard-notes">{{ $meeting->notes }}</p>
                        @endif

                        @php
                            $isBot = \App\Services\BotDetectionService::isBotOrAi();
                        @endphp
                        @if($group && $group->phone && !$isBot)
                        <div data-nosnippet class="mcard-contact"
                             x-show="revealed"
                             x-transition:enter="transition ease-out duration-300"
                             x-transition:enter-start="opacity-0 transform -translate-y-2"
                             x-transition:enter-end="opacity-100 transform translate-y-0"
                             x-cloak
                             @if(!auth()->check()) style="display: none;" @endif>
                            @auth
                                <x-fas-user-circle style="width:16px; height:16px;"/>
                                {{ $direction === 'rtl' ? $group->ar_gsr_name : $group->en_gsr_name }}
                                <br />
                                <x-fas-mobile-alt style="width:16px; height:16px;"/>
                                <a href="tel:{{ $group->phone }}" rel="nofollow" dir="ltr" style="direction: ltr !important; unicode-bidi: embed;">
                                    {{ $group->phone }}
                                </a>
                            @else
                                <x-fas-user-circle style="width:16px; height:16px;"/>
                                <span x-text="gsrName"></span>
                                <br />
                                <x-fas-mobile-alt style="width:16px; height:16px;"/>
                                <a :href="'tel:' + gsrPhone" x-text="gsrPhone" rel="nofollow" dir="ltr" style="direction: ltr !important; unicode-bidi: embed;"></a>
                            @endauth
                        </div>
                        @endif

                        @unless($isSuspended)
                            <div class="mcard-actions">
                                @if($link !== '')
                                    <a class="mcard-main" href="{{ $link }}" target="_blank" rel="noopener">
                                        <i class="bi {{ $joinsOnline ? 'bi-camera-video-fill' : 'bi-geo-alt-fill' }}" aria-hidden="true"></i>
                                        {{ $joinsOnline ? __('messages.schedule_join') : __('messages.schedule_directions') }}
                                        <span class="visually-hidden">: {{ $shareGroupName }}</span>
                                    </a>
                                @endif
                                <a class="mcard-more" href="https://api.whatsapp.com/send?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener">
                                    <i class="bi bi-whatsapp" aria-hidden="true"></i>{{ __('messages.schedule_share') }}
                                </a>
                                @if($joinsOnline)
                                    <button type="button" class="mcard-more" data-url="{{ $link }}" data-name="{{ $shareGroupName }}"
                                            onclick="window.openZoomQrModal && window.openZoomQrModal(this.dataset.url, this.dataset.name)" title="{{ __('messages.zoom_meeting_qr') }}">
                                        <i class="bi bi-qr-code" aria-hidden="true"></i>QR
                                    </button>
                                @endif
                                @if($joinsOnline || $isOnline)
                                    <a class="mcard-more" href="https://wa.me/201060933888" target="_blank" rel="noopener">
                                        <i class="bi bi-headset" aria-hidden="true"></i>{{ __('messages.Helpline') }}
                                    </a>
                                @endif
                            </div>
                        @endunless
                        </article>
                    </div>
            @endforeach
        </div>
    </section>
@endforeach
