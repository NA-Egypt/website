<?php

namespace App\Console\Commands;

use App\Services\SharedArchiveFolders;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RefreshSharedArchiveFolders extends Command
{
    protected $signature = 'onedrive:refresh-shared-folders
                            {--details : Also show how each folder is shared}';

    protected $description = 'Check which synced archive folders are shared on OneDrive (read-only; the sync is not affected)';

    public function handle(SharedArchiveFolders $shared): int
    {
        try {
            $result = $shared->refresh((bool) $this->option('details'));
        } catch (\Throwable $e) {
            // A warning, not an error: the last good list stays in use and the next run retries.
            Log::warning('Shared archive folder check failed: '.$e->getMessage());
            $this->error('Check failed, last good list kept: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(count($result['folders']).' shared folders in the archive:');
        foreach ($result['folders'] as $folder) {
            $how = $result['sharing'][$folder] ?? null;
            $this->line('  '.($folder === '' ? '(the whole archive)' : $folder).($how ? " [{$how}]" : ''));
        }

        if ($result['not_synced'] !== []) {
            $this->warn('Shared on OneDrive but not synced, so not in the archive:');
            foreach ($result['not_synced'] as $folder) {
                $this->line('  '.$folder);
            }
        }

        $this->line('The archive is '.($shared->enabled() ? 'limited to these folders.' : 'NOT limited yet (the setting is off).'));

        return self::SUCCESS;
    }
}
