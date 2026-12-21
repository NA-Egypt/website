<?php

namespace App\Console\Commands;

use App\Mail\OpsAlertMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SendFailedJobsReport extends Command
{
    protected $signature = 'ops:failed-jobs {--hours=24 : How far back to look}';

    protected $description = 'Email the queue jobs that failed recently (sends nothing if none did)';

    public function handle(): int
    {
        $to = config('ops.alert_email');
        if (! $to) {
            $this->info('OPS_ALERT_EMAIL is not set; nothing sent.');

            return self::SUCCESS;
        }

        $hours = max(1, (int) $this->option('hours'));
        $jobs = DB::table('failed_jobs')
            ->where('failed_at', '>=', now()->subHours($hours))
            ->orderByDesc('failed_at')
            ->get(['uuid', 'queue', 'payload', 'exception', 'failed_at']);

        if ($jobs->isEmpty()) {
            $this->info("No failed jobs in the last {$hours} hour(s).");

            return self::SUCCESS;
        }

        $lines = [
            $jobs->count().' queue job(s) failed on '.config('app.url')." in the last {$hours} hour(s).",
            '',
            'On the server, in /var/www/new:',
            '  php artisan queue:retry <uuid>    run one again',
            '  php artisan queue:forget <uuid>   drop it',
            '',
        ];
        foreach ($jobs as $job) {
            $name = json_decode($job->payload, true)['displayName'] ?? 'unknown job';
            $lines[] = str_repeat('-', 60);
            $lines[] = "{$name}  ({$job->failed_at}, queue: {$job->queue})";
            $lines[] = 'uuid: '.$job->uuid;
            $lines[] = Str::limit(Str::before((string) $job->exception, "\n"), 400);
            $lines[] = '';
        }

        Mail::to($to)->send(new OpsAlertMail($jobs->count().' failed queue job(s)', implode("\n", $lines)));
        $this->info("Sent report of {$jobs->count()} failed job(s) to {$to}.");

        return self::SUCCESS;
    }
}
