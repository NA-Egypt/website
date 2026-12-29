{{-- Saved notifications of the signed-in person. Opening one marks it as read (resources/js/notifications.js). --}}
@php
    $bell = new \App\Services\NotificationBell(auth()->user());
    $unread = $bell->unreadCount();
    $notifications = $bell->latest();
@endphp
<li class="nav-item dropdown me-2">
    <button type="button" class="bell-button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
            aria-label="{{ $unread ? __('messages.dashboard_home.notifications_unread', ['count' => $unread]) : __('messages.dashboard_home.notifications') }}">
        <i class="bi bi-bell" aria-hidden="true"></i>
        @if ($unread)
            <span class="bell-count" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </button>
    <div class="dropdown-menu {{ app()->getLocale() === 'ar' ? 'dropdown-menu-start' : 'dropdown-menu-end' }} bell-menu">
        <div class="bell-head">
            <strong>{{ __('messages.dashboard_home.notifications') }}</strong>
            @if ($unread)
                <form method="POST" action="{{ route('notifications.read_all') }}">
                    @csrf
                    <button type="submit">{{ __('messages.dashboard_home.mark_all_read') }}</button>
                </form>
            @endif
        </div>
        @forelse ($notifications as $item)
            <a class="bell-item {{ $item['unread'] ? 'is-unread' : '' }}" @if ($item['url']) href="{{ $item['url'] }}" @endif
               @if ($item['unread']) data-read-url="{{ route('notifications.read', $item['id']) }}" @endif>
                <strong>{{ $item['title'] }}</strong>
                <span dir="auto">{{ $item['body'] }}</span>
                <small>{{ $item['time'] }}</small>
            </a>
        @empty
            <p class="bell-empty">{{ __('messages.dashboard_home.no_notifications') }}</p>
        @endforelse
    </div>
</li>
<style>
    .bell-button { position: relative; width: 44px; height: 44px; border: 1px solid var(--glass-border); border-radius: 50%; font-size: 1.2rem; color: var(--text-primary); background: rgba(0, 0, 0, .03); }
    .bell-button:hover { background: rgba(37, 99, 235, .1); }
    .bell-count { position: absolute; top: -3px; inset-inline-end: -4px; min-width: 20px; padding: 0 5px; border-radius: 99px; font-size: .72rem; font-weight: 700; line-height: 20px; color: #fff; background: #b91c1c; }
    .bell-menu { width: min(360px, calc(100vw - 24px)); max-height: min(70vh, 520px); overflow-y: auto; padding: 0; border-radius: 14px; box-shadow: 0 12px 36px rgba(0, 0, 0, .18); }
    .bell-head { display: flex; align-items: center; justify-content: space-between; min-height: 48px; padding: 6px 14px; border-bottom: 1px solid var(--glass-border); }
    .bell-head form { margin: 0; }
    .bell-head button { min-height: 36px; border: 0; font-weight: 600; font-size: .85rem; color: #1d4ed8; background: transparent; }
    .bell-item { display: block; padding: 10px 14px; border-bottom: 1px solid rgba(0, 0, 0, .06); color: #1a202c; text-decoration: none; white-space: normal; }
    .bell-item[href]:hover, .bell-item[href]:focus-visible { background: rgba(37, 99, 235, .08); color: #1a202c; }
    .bell-item.is-unread { border-inline-start: 4px solid #1d4ed8; background: rgba(37, 99, 235, .05); }
    .bell-item strong, .bell-item span, .bell-item small { display: block; overflow-wrap: anywhere; }
    .bell-item span { font-size: .88rem; }
    .bell-item small { color: #4a5568; }
    .bell-empty { margin: 0; padding: 20px 14px; text-align: center; color: #4a5568; }
    @media (max-width: 575.98px) {
        .top-header .navbar .bell-menu { position: fixed !important; inset: 64px 12px auto !important; width: calc(100vw - 24px) !important; min-width: 0 !important; margin: 0 !important; transform: none !important; }
    }
</style>
