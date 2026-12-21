<?php

namespace App\Console\Commands;

use App\Mail\OpsAlertMail;
use App\Support\ErrorDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendErrorDigest extends Command
{
    protected $signature = 'ops:error-digest';

    protected $description = 'Email the errors logged since the last digest (sends nothing if there were none)';

    public function handle(ErrorDigest $digest): int
    {
        $to = config('ops.alert_email');
        if (! $to) {
            $this->info('OPS_ALERT_EMAIL is not set; nothing sent.');

            return self::SUCCESS;
        }

        $items = $digest->pull();
        if ($items === []) {
            $this->info('No errors since the last digest.');

            return self::SUCCESS;
        }

        $total = array_sum(array_column($items, 'count'));
        $max = (int) config('ops.digest_max_items', 25);

        $lines = [
            "{$total} error(s) of ".count($items).' kind(s) were logged on '.config('app.url').' since the last digest.',
            'Full details are in storage/logs/laravel.log on the server.',
            '',
        ];
        foreach (array_slice($items, 0, $max) as $i => $item) {
            $lines[] = str_repeat('-', 60);
            $lines[] = ($i + 1).'. '.strtoupper($item['level'])." x{$item['count']}  ({$item['first']} → {$item['last']})";
            $lines[] = $item['message'];
            if ($item['where']) {
                $lines[] = "at {$item['where']}";
            }
            $lines[] = "on {$item['url']}";
            $lines[] = '';
        }
        if (count($items) > $max) {
            $lines[] = '…and '.(count($items) - $max).' more kind(s); see the log.';
        }

        Mail::to($to)->send(new OpsAlertMail("{$total} error(s) in the last hour", implode("\n", $lines)));
        $this->info("Sent digest of {$total} error(s) to {$to}.");

        return self::SUCCESS;
    }
}
