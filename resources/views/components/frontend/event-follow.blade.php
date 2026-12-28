{{--
    "Follow NA Egypt activities": the person's own calendar app reads our feed, so nobody signs up for anything.
    Without JavaScript the button subscribes directly.
--}}
@php
    $feed = route('frontend.events.feed');
    $webcal = preg_replace('/^https?/', 'webcal', $feed);
@endphp
@once
<div class="ev-follow">
    <i class="bi bi-calendar-heart" aria-hidden="true"></i>
    <p><strong>{{ __('messages.events_follow_title') }}</strong> {{ __('messages.events_follow_intro') }}</p>
    <a class="ev-btn ev-btn-quiet" id="followOpen" href="{{ $webcal }}">{{ __('messages.events_follow') }}</a>
</div>

<dialog id="followDialog" class="ev-follow-dialog" aria-labelledby="followTitle">
    <button type="button" class="ev-follow-close" data-close aria-label="{{ __('messages.Close') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    <h2 id="followTitle">{{ __('messages.events_follow_dialog') }}</h2>
    <p>{{ __('messages.events_follow_how') }}</p>

    <div class="ev-follow-ways">
        <section data-way="apple">
            <h3><i class="bi bi-apple" aria-hidden="true"></i>{{ __('messages.events_follow_apple') }}</h3>
            <p>{{ __('messages.events_follow_apple_how') }}</p>
            <a class="ev-btn" href="{{ $webcal }}">{{ __('messages.events_follow_apple_button') }}</a>
        </section>
        <section data-way="google">
            <h3><i class="bi bi-android2" aria-hidden="true"></i>{{ __('messages.events_follow_google') }}</h3>
            <p>{{ __('messages.events_follow_google_how') }}</p>
            <a class="ev-btn" href="https://calendar.google.com/calendar/r?cid={{ urlencode($webcal) }}" target="_blank" rel="noopener noreferrer">{{ __('messages.events_follow_google_button') }}</a>
            <button type="button" class="ev-btn" id="followSend" hidden><span role="status">{{ __('messages.events_follow_send') }}</span></button>
        </section>
        <section>
            <h3><i class="bi bi-link-45deg" aria-hidden="true"></i>{{ __('messages.events_follow_other') }}</h3>
            <p>{{ __('messages.events_follow_other_how') }}</p>
            <input type="text" id="followLink" value="{{ $feed }}" readonly dir="ltr" aria-label="{{ __('messages.events_follow_link') }}">
            <button type="button" class="ev-btn ev-btn-quiet" id="followCopy"><span role="status">{{ __('messages.events_copy_link') }}</span></button>
        </section>
    </div>

    <p class="ev-follow-note"><i class="bi bi-shield-check" aria-hidden="true"></i><span>{{ __('messages.events_follow_privacy') }}</span></p>
</dialog>

<style>
    .ev-follow { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin: 14px 0; padding: 12px 14px; border: 1px solid #b6d3de; border-radius: 16px; background: #f0f8fb; text-align: start; }
    .ev-follow > i { font-size: 1.4rem; color: #00698f; }
    .ev-follow p { flex: 1 1 200px; margin: 0; color: #334155; font-size: .95rem; text-align: start; }
    .ev-follow strong { display: block; color: #1f2937; }

    .ev-follow-dialog { width: calc(100% - 24px); max-width: 480px; max-height: calc(100dvh - 24px); margin: auto; padding: 20px; border: 0; border-radius: 20px; background: #fff; color: #1f2937; text-align: start; }
    .ev-follow-dialog::backdrop { background: rgba(15, 23, 42, .5); }
    .ev-follow-dialog :is(h2, h3, p) { text-align: start; }
    .ev-follow-dialog h2 { margin: 0 0 6px; padding-inline-end: 40px; font-size: 1.25rem; }
    .ev-follow-dialog p { margin: 0 0 10px; color: #475569; font-size: .95rem; line-height: 1.65; }
    .ev-follow-ways { display: flex; flex-direction: column; }
    .ev-follow-ways section { padding: 14px 0; border-top: 1px solid #e2e8f0; }
    .ev-follow-ways section.is-mine { order: -1; }
    .ev-follow-dialog h3 { display: flex; align-items: center; gap: 8px; margin: 0 0 4px; font-size: 1.02rem; font-weight: 700; color: #1f2937; }
    .ev-follow-dialog h3 i { color: #00698f; }
    .ev-follow-ways .ev-btn { width: 100%; }
    .ev-follow-dialog input { width: 100%; min-height: 44px; margin-bottom: 8px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 12px; background: #f8fafc; color: #334155; font-size: .9rem; }
    .ev-follow-dialog .ev-follow-note { display: flex; gap: 10px; margin: 0; padding: 12px; border-radius: 12px; background: #fef9e7; color: #4a3a05; font-size: .9rem; }
    .ev-follow-close { position: absolute; top: 10px; inset-inline-end: 10px; width: 44px; height: 44px; border: 0; border-radius: 12px; background: none; color: #475569; }
    #followDialog .ev-follow-close:focus-visible { outline: 3px solid #f59e0b !important; outline-offset: -4px !important; box-shadow: none !important; }
    .ev-follow-dialog [hidden] { display: none !important; }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const dialog = document.getElementById('followDialog');
        if (typeof dialog.showModal !== 'function') return; // very old browser: the button subscribes directly

        // The person's own phone comes first
        const mine = /android/i.test(navigator.userAgent) ? 'google' : /iphone|ipad|mac/i.test(navigator.userAgent) ? 'apple' : null;
        if (mine) dialog.querySelector(`[data-way="${mine}"]`).classList.add('is-mine');

        document.getElementById('followOpen').addEventListener('click', function (e) {
            e.preventDefault();
            dialog.showModal();
        });
        dialog.addEventListener('click', function (e) {
            if (e.target === dialog || e.target.closest('[data-close]')) dialog.close();
        });

        async function copy(button, text) {
            const label = button.querySelector('span');
            const original = button.dataset.label ??= label.textContent;
            try {
                await navigator.clipboard.writeText(text);
                label.textContent = {{ Js::from(__('messages.events_copied')) }};
            } catch (error) {
                label.textContent = {{ Js::from(__('messages.events_follow_copy_failed')) }};
            }
            setTimeout(() => { label.textContent = original; }, 3000);
        }

        const link = document.getElementById('followLink');
        document.getElementById('followCopy').addEventListener('click', function () {
            link.select();
            copy(this, link.value);
        });

        // Google's button does nothing useful on an Android phone: offer to send this page to a computer instead
        const send = document.getElementById('followSend');
        if (mine === 'google') {
            send.hidden = false;
            send.previousElementSibling.hidden = true;
        }
        send.addEventListener('click', async function () {
            const url = {{ Js::from(route('frontend.events')) }};
            if (!navigator.share) return copy(send, url);
            try {
                await navigator.share({ url });
            } catch (error) {
                if (error.name !== 'AbortError') copy(send, url);
            }
        });
    });
</script>
@endonce
