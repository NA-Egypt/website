{{--
    The one place that tells people what just happened. Controllers only need
    ->with('success' | 'error' | 'warning' | 'info', $message), plus
    ->with('undo_url', $url) when a delete can be undone.
    Behaviour and window.naNotify() live in resources/js/notify.js.
--}}
<div id="na-notices" data-undo-failed="{{ __('messages.undo_failed') }}">
    @foreach (['error', 'warning', 'success', 'info'] as $type)
        @if (is_string(session($type)) && session($type) !== '')
            @php $undoUrl = $type === 'success' ? session('undo_url') : null; @endphp
            <x-flash-notice :$type :message="session($type)" :$undoUrl :with-undo="filled($undoUrl)" />
        @endif
    @endforeach
</div>
@foreach (['success', 'error', 'warning', 'info'] as $type)
    <template id="na-notice-{{ $type }}"><x-flash-notice :$type :with-undo="$type === 'success'" /></template>
@endforeach

<style>
    #na-notices {
        position: fixed;
        top: {{ session()->has('impersonated_by') ? 120 : 80 }}px;
        left: 0;
        right: 0;
        z-index: 1090;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        padding: 0 12px;
        pointer-events: none;
    }
    .na-notice {
        display: flex;
        align-items: center;
        gap: 12px;
        width: 100%;
        max-width: 560px;
        padding: 6px 6px 6px 16px;
        color: #1a202c;
        background: #fff;
        border: 1px solid rgba(0, 0, 0, .1);
        border-inline-start: 5px solid var(--na-notice-color);
        border-radius: 12px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, .18);
        pointer-events: auto;
    }
    [dir="rtl"] .na-notice { padding: 6px 16px 6px 6px; }
    .na-notice-success { --na-notice-color: #15803d; }
    .na-notice-error { --na-notice-color: #b91c1c; }
    .na-notice-warning { --na-notice-color: #b45309; }
    .na-notice-info { --na-notice-color: #1d4ed8; }
    .na-notice > i { color: var(--na-notice-color); font-size: 1.25rem; }
    .na-notice-text { flex: 1; min-width: 0; font-weight: 600; overflow-wrap: anywhere; }
    .na-notice-undo { margin: 0; }
    .na-notice button { min-width: 44px; min-height: 44px; border: 0; border-radius: 8px; background: transparent; }
    .na-notice-undo button { padding: 0 14px; font-weight: 700; color: #1d4ed8; background: #eff6ff; white-space: nowrap; }
    .na-notice-undo button:hover { background: #dbeafe; }
    .na-notice-undo button:disabled { opacity: .5; }
    .na-notice-close { color: #4a5568; }
    .na-notice button:focus-visible { outline: 2px solid #1d4ed8; outline-offset: 1px; }
    @media (prefers-reduced-motion: no-preference) {
        .na-notice { animation: na-notice-in .2s ease-out; }
        @keyframes na-notice-in { from { opacity: 0; transform: translateY(-10px); } }
    }
    @media print { #na-notices { display: none; } }
</style>
