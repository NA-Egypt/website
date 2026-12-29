<?php

namespace App\Services;

use App\Models\User;
use App\Services\LiteratureRequests\LiteratureRequestAccess;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/** What the bell in the dashboard header shows. */
final class NotificationBell
{
    private const SHOWN = 8;

    public function __construct(private readonly User $user) {}

    public function unreadCount(): int
    {
        return $this->user->unreadNotifications()->count();
    }

    /** @return Collection<int, array{id: string, title: string, body: string, url: ?string, unread: bool, time: string}> */
    public function latest(): Collection
    {
        // Unread first, so an old one still waiting is not pushed out by newer read ones.
        return $this->user->notifications()->reorder()
            ->orderByRaw('read_at is not null')->latest()->limit(self::SHOWN)->get()
            ->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'title' => $this->title($notification->data),
                'body' => $this->body($notification->data),
                'url' => $this->url($notification->data),
                'unread' => $notification->unread(),
                'time' => $notification->created_at?->diffForHumans() ?? '',
            ])->toBase();
    }

    /**
     * Stored titles are in the language of the moment they were sent; use the reader's.
     *
     * @param  array<string, mixed>  $data
     */
    private function title(array $data): string
    {
        $key = 'messages.notifications.'.($data['type'] ?? '').'_title';

        return Lang::has($key) ? __($key) : (string) ($data['title'] ?? '');
    }

    /** @param  array<string, mixed>  $data */
    private function body(array $data): string
    {
        $body = (string) ($data['body'] ?? '');

        // Slip texts were saved with the internal type code, which means nothing to people.
        return isset($data['slip_type']) ? trim(preg_replace('/\s*\('.preg_quote((string) $data['slip_type'], '/').'\)/', '', $body) ?? $body) : $body;
    }

    /** @param  array<string, mixed>  $data */
    private function url(array $data): ?string
    {
        // Stored by a background worker, which knows neither the reader's language nor always the host.
        if ($path = parse_url((string) ($data['url'] ?? ''), PHP_URL_PATH)) {
            return LaravelLocalization::getLocalizedURL(null, url($path)) ?: url($path);
        }

        return match ($data['type'] ?? '') {
            'literature_request_submitted', 'literature_request_returned' => LiteratureRequestAccess::isServiceBodyStaff($this->user)
                ? route('literature-requests.treasurer') : null,
            'literature_request_approved' => $this->user->hasRole('Lit User') ? route('literature-requests.committee') : null,
            'literature_request_dispatched' => isset($data['literature_request_id'])
                ? route('committee-literature.show', $data['literature_request_id']) : null,
            default => null,
        };
    }
}
