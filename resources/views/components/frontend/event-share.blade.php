{{-- "Add to calendar" and "Share". Both open without JavaScript; the script adds the phone's own share menu. --}}
@props(['show'])
@inject('export', 'App\Services\EventCalendarExport')
@unless($show->isOver())
    <details class="ev-drop" data-drop>
        <summary class="ev-btn ev-btn-quiet"><i class="bi bi-calendar-plus" aria-hidden="true"></i><span>{{ __('messages.events_add_to_calendar') }}</span></summary>
        <div>
            <a href="{{ $export->googleUrl($show->event) }}" target="_blank" rel="noopener noreferrer"><i class="bi bi-google" aria-hidden="true"></i>{{ __('messages.events_google_calendar') }}</a>
            <a href="{{ $show->icsUrl() }}"><i class="bi bi-calendar-event" aria-hidden="true"></i>{{ __('messages.events_ics_calendar') }}</a>
            @if($show->event->isRecurring())
                <p>{{ __('messages.events_this_date_only') }}</p>
            @endif
        </div>
    </details>
@endunless
<details class="ev-drop" data-drop data-share-title="{{ $show->event->title }}" data-share-text="{{ $show->shareText() }}" data-share-url="{{ $show->url() }}">
    <summary class="ev-btn ev-btn-quiet"><i class="bi bi-share" aria-hidden="true"></i><span>{{ __('messages.events_share') }}</span></summary>
    <div>
        <a href="{{ $show->whatsappUrl() }}" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp" aria-hidden="true"></i>{{ __('messages.events_share_whatsapp') }}</a>
        <button type="button" data-copy><i class="bi bi-link-45deg" aria-hidden="true"></i><span role="status">{{ __('messages.events_copy_link') }}</span></button>
    </div>
</details>
@once
    <script>
        document.addEventListener('click', async function (e) {
            const share = e.target.closest('[data-share-url] > summary');
            const phone = window.matchMedia('(pointer: coarse)').matches;
            if (share && phone && navigator.share) {
                e.preventDefault();
                const { shareTitle: title, shareText: text, shareUrl: url } = share.parentElement.dataset;
                try {
                    await navigator.share({ title, text, url });
                } catch (error) {
                    // Closing the phone's menu is fine; if it could not open, show ours
                    if (error.name !== 'AbortError') share.parentElement.open = true;
                }
                return;
            }

            const copy = e.target.closest('[data-copy]');
            if (copy) {
                const label = copy.querySelector('span');
                const original = copy.dataset.label ??= label.textContent;
                try {
                    await navigator.clipboard.writeText(copy.closest('[data-share-url]').dataset.shareUrl);
                    label.textContent = {{ Js::from(__('messages.events_copied')) }};
                } catch (error) {
                    label.textContent = {{ Js::from(__('messages.events_copy_failed')) }};
                }
                setTimeout(() => { label.textContent = original; }, 3000);
                return;
            }

            document.querySelectorAll('[data-drop][open]').forEach((drop) => {
                if (!drop.contains(e.target)) drop.open = false;
            });
        });
        document.addEventListener('keydown', function (e) {
            const drop = e.key === 'Escape' && document.querySelector('[data-drop][open]');
            if (drop) {
                drop.open = false;
                drop.querySelector('summary').focus();
            }
        });
    </script>
@endonce
