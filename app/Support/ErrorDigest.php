<?php

namespace App\Support;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Collects logged errors between digest emails. Each distinct error (same
 * exception class and code line, or the same message with numbers ignored)
 * is kept once, with a count, first/last time, a sample message and URL.
 * Stored in the cache, so it works when the database is the thing failing.
 */
class ErrorDigest
{
    private const INDEX = 'ops:error-digest:index';

    private const TTL_SECONDS = 2 * 24 * 3600;

    private const LEVELS = ['error', 'critical', 'alert', 'emergency'];

    private static bool $recording = false;

    public function record(MessageLogged $event): void
    {
        if (! in_array($event->level, self::LEVELS, true) || ! config('ops.alert_email') || self::$recording) {
            return;
        }

        // Anything that fails while recording must not be recorded again.
        self::$recording = true;
        try {
            $exception = $event->context['exception'] ?? null;
            $key = $this->fingerprint($event->message, $exception instanceof Throwable ? $exception : null);
            $now = now()->toDateTimeString();
            $itemKey = "ops:error-digest:item:{$key}";

            $item = Cache::get($itemKey) ?? [
                'level' => $event->level,
                'message' => Str::limit($event->message, 500),
                'where' => $exception instanceof Throwable ? $this->where($exception) : null,
                'url' => app()->runningInConsole() ? 'console: '.implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 3)) : request()->fullUrl(),
                'first' => $now,
                'count' => 0,
            ];
            $item['count']++;
            $item['last'] = $now;
            Cache::put($itemKey, $item, self::TTL_SECONDS);

            $index = Cache::get(self::INDEX, []);
            if (! in_array($key, $index, true)) {
                $index[] = $key;
                Cache::put(self::INDEX, $index, self::TTL_SECONDS);
            }
        } catch (Throwable) {
            // Alerting is best effort; never break the request that logged.
        } finally {
            self::$recording = false;
        }
    }

    /**
     * Take everything collected so far, most frequent first, and start over.
     *
     * @return list<array<string, mixed>>
     */
    public function pull(): array
    {
        $items = [];
        foreach (Cache::pull(self::INDEX, []) as $key) {
            if ($item = Cache::pull("ops:error-digest:item:{$key}")) {
                $items[] = $item;
            }
        }

        usort($items, fn ($a, $b) => $b['count'] <=> $a['count']);

        return $items;
    }

    private function fingerprint(string $message, ?Throwable $exception): string
    {
        $basis = $exception
            ? $exception::class.'@'.$this->where($exception)
            : preg_replace('/\d+/', 'N', Str::limit($message, 200, ''));

        return sha1((string) $basis);
    }

    private function where(Throwable $exception): string
    {
        return Str::after($exception->getFile(), base_path().'/').':'.$exception->getLine();
    }
}
