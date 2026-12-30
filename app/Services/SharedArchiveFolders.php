<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Which synced archive folders are shared on OneDrive, so the report archive
 * can show only those. Read-only towards OneDrive and separate from the sync:
 * it never writes rclone.conf, the storage box or the sync's cache entries.
 */
class SharedArchiveFolders
{
    public const CACHE_KEY = 'archive_shared_folders';

    /** Marks download links made by the agenda archive, which is not limited to shared folders. */
    public const AGENDA_LINK_PREFIX = 'agenda:';

    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    /** @var list<string>|null */
    private ?array $folders = null;

    private bool $loaded = false;

    public function __construct(private ReportArchiver $archiver) {}

    public function enabled(): bool
    {
        return (bool) config('services.onedrive.archive_shared_only', false);
    }

    /**
     * Shared folder paths from the last successful check, or null if there has been none.
     *
     * @return list<string>|null
     */
    public function folders(): ?array
    {
        if (! $this->loaded) {
            $this->folders = Cache::get(self::CACHE_KEY)['folders'] ?? null;
            $this->loaded = true;
        }

        return $this->folders;
    }

    /**
     * Whether the archive may show this file or folder: it is a shared folder or inside one.
     * Always true while the filter is off; always false until a check has succeeded.
     */
    public function allows(string $path): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        $path = $this->normalize($path);
        if ($path === null) {
            return false;
        }

        foreach ($this->folders() ?? [] as $folder) {
            if ($folder === '' || $path === $folder || str_starts_with($path, $folder.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the folder is allowed or has a shared folder somewhere below it.
     */
    public function allowsAnythingIn(string $path): bool
    {
        if ($this->allows($path)) {
            return true;
        }

        $path = $this->normalize($path);
        if ($path === null) {
            return false;
        }

        foreach ($this->folders() ?? [] as $folder) {
            if ($path === '' || str_starts_with($folder, $path.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ask OneDrive which synced folders are shared and remember the answer.
     * Throws without touching the last good list when anything goes wrong.
     *
     * @return array{folders: list<string>, not_synced: list<string>, sharing: array<string, string>, checked_at: string}
     */
    public function refresh(bool $withDetails = false): array
    {
        $index = Cache::get('storagebox_archive_dirs_list');
        if (! is_array($index) || $index === []) {
            throw new RuntimeException('The archive index is empty; run after the next sync.');
        }

        $synced = [];
        foreach ($index as $dir) {
            $path = $this->normalize(is_array($dir) ? ($dir['path'] ?? '') : (string) $dir);
            if ($path !== null) {
                $synced[$path] = true;
            }
        }

        $remote = $this->remoteSettings();
        $http = Http::withToken($remote['access_token'])->acceptJson()->timeout(30);
        $drive = self::GRAPH.($remote['drive_id'] ? '/drives/'.rawurlencode($remote['drive_id']) : '/me/drive');

        $found = [];
        $notSynced = [];
        $remotePath = trim((string) config('services.onedrive.remote_path', ''), '/');

        if ($remotePath === '') {
            $queue = [['', $drive.'/root']];
        } else {
            $encoded = implode('/', array_map('rawurlencode', explode('/', $remotePath)));
            $start = $this->get($http, $drive.'/root:/'.$encoded.'?$select=id,name,folder,shared');
            $queue = [['', $drive.'/items/'.rawurlencode($start['id'])]];
            if (isset($start['shared'])) {
                $found[''] = $start['id'];
                $queue = [];
            }
        }

        while ($queue !== []) {
            [$parent, $url] = array_shift($queue);

            foreach ($this->childFolders($http, $url) as $item) {
                $remoteName = ltrim($parent.'/'.$item['name'], '/');

                // The storage box root already is "Archives", and the sync skips a OneDrive folder of that name.
                if ($remoteName === 'Archives' && $this->archiver->diskRootIsArchives()) {
                    continue;
                }

                $path = $this->normalize($remoteName);
                if ($path === null) {
                    continue;
                }

                $isShared = isset($item['shared']);
                if (! isset($synced[$path])) {
                    if ($isShared) {
                        $notSynced[] = $path;
                    }

                    continue;
                }

                if ($isShared) {
                    $found[$path] = $item['id'];
                } else {
                    $queue[] = [$remoteName, $drive.'/items/'.rawurlencode($item['id'])];
                }
            }
        }

        $sharing = [];
        if ($withDetails) {
            foreach ($found as $path => $id) {
                $sharing[(string) $path] = $this->describeSharing($http, $drive.'/items/'.rawurlencode($id).'/permissions');
            }
        }

        // PHP turns numeric names such as "2026" into integer keys.
        $folders = array_map('strval', array_keys($found));
        sort($folders, SORT_STRING);
        $checkedAt = now()->toIso8601String();

        Cache::forever(self::CACHE_KEY, ['folders' => $folders, 'checked_at' => $checkedAt]);
        $this->folders = $folders;
        $this->loaded = true;

        return ['folders' => $folders, 'not_synced' => $notSynced, 'sharing' => $sharing, 'checked_at' => $checkedAt];
    }

    /**
     * Path below the archive root, without the "Archives/" the explorer adds. Null for unsafe paths.
     */
    private function normalize(string $path): ?string
    {
        $parts = array_values(array_filter(
            explode('/', str_replace('\\', '/', $path)),
            fn (string $part) => $part !== '' && $part !== '.'
        ));

        if (in_array('..', $parts, true)) {
            return null;
        }

        if (($parts[0] ?? null) === 'Archives') {
            array_shift($parts);
        }

        return implode('/', $parts);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function childFolders(PendingRequest $http, string $itemUrl): array
    {
        $folders = [];
        $url = $itemUrl.'/children?$select=id,name,folder,shared&$top=200';

        while ($url !== null) {
            $page = $this->get($http, $url);
            foreach ($page['value'] ?? [] as $item) {
                if (isset($item['folder'], $item['id'], $item['name'])) {
                    $folders[] = $item;
                }
            }
            $url = $page['@odata.nextLink'] ?? null;
        }

        return $folders;
    }

    /**
     * How a folder is shared, without naming anyone.
     */
    private function describeSharing(PendingRequest $http, string $url): string
    {
        $kinds = [];
        foreach ($this->get($http, $url)['value'] ?? [] as $permission) {
            if (in_array('owner', $permission['roles'] ?? [], true)) {
                continue;
            }
            $kinds[match ($permission['link']['scope'] ?? null) {
                'anonymous' => 'anyone with the link',
                'organization' => 'organisation link',
                default => 'specific people',
            }] = true;
        }

        return $kinds === [] ? 'owner only' : implode(', ', array_keys($kinds));
    }

    /**
     * @return array<string, mixed>
     */
    private function get(PendingRequest $http, string $url): array
    {
        // Paging links come from the response: never send the token anywhere else.
        if (! str_starts_with($url, 'https://graph.microsoft.com/')) {
            throw new RuntimeException('Unexpected address in a OneDrive response.');
        }

        $response = $http->get($url);
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('OneDrive answered with status '.$response->status().'.');
        }

        return $response->json();
    }

    /**
     * Read the sync's current sign-in. The sync renews it; this never does.
     *
     * @return array{access_token: string, drive_id: string|null}
     */
    private function remoteSettings(): array
    {
        $file = (string) config('services.onedrive.rclone_config');
        $remote = trim((string) config('services.onedrive.remote', 'onedrive'), ':');
        $lines = is_file($file) && is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;
        if ($lines === false) {
            throw new RuntimeException('The OneDrive sign-in file cannot be read.');
        }

        $settings = [];
        $inSection = false;
        foreach ($lines as $line) {
            $line = trim($line);
            if (preg_match('/^\[(.+)\]$/', $line, $match)) {
                $inSection = strcasecmp($match[1], $remote) === 0;
            } elseif ($inSection && str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $settings[trim($key)] = trim($value);
            }
        }

        $token = json_decode($settings['token'] ?? '', true);
        if (! is_array($token) || empty($token['access_token'])) {
            throw new RuntimeException('OneDrive is not connected.');
        }

        // rclone writes nanoseconds, which not every date parser accepts.
        $expiry = preg_replace('/\.\d+/', '', (string) ($token['expiry'] ?? ''));
        if ($expiry !== '' && Carbon::parse($expiry)->isPast()) {
            throw new RuntimeException('The OneDrive sign-in has expired; the next sync renews it.');
        }

        return ['access_token' => $token['access_token'], 'drive_id' => ($settings['drive_id'] ?? '') ?: null];
    }
}
