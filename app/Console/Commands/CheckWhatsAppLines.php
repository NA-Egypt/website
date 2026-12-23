<?php

namespace App\Console\Commands;

use App\Mail\OpsAlertMail;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Emails when a WhatsApp line goes down and when it is back. Read-only: it
 * lists the gateway's devices and never connects, creates or logs out a line.
 *
 * Watched lines are the default one (WHATSAPP_DEVICE_ID) and any line seen
 * connected before, so empty slots that were never paired are ignored.
 */
class CheckWhatsAppLines extends Command
{
    public const CACHE_KEY = 'ops:whatsapp-lines';

    /** Failed checks in a row before alerting, so a brief reconnect is not reported. */
    private const CHECKS_BEFORE_ALERT = 2;

    protected $signature = 'ops:whatsapp-lines';

    protected $description = 'Email when a WhatsApp line disconnects or reconnects';

    public function handle(WhatsAppClient $client): int
    {
        $to = config('ops.alert_email');
        if (! $to) {
            $this->info('OPS_ALERT_EMAIL is not set; nothing checked.');

            return self::SUCCESS;
        }

        $result = $client->listDevices();
        $reachable = (bool) $result['success'];
        $states = collect($result['devices'])->pluck('state', 'id');
        $default = (string) config('whatsapp.device_id');

        /** @var array<string, array{misses: int, down_since: ?string, alerted: bool}> $lines */
        $lines = Cache::get(self::CACHE_KEY, []);
        $healthy = ['misses' => 0, 'down_since' => null, 'alerted' => false];
        $lines[$default] ??= $healthy;
        foreach ($states as $id => $state) {
            if ($state === 'logged_in') {
                $lines[$id] ??= $healthy;
            }
        }

        $down = $back = [];
        $after = $lines;
        foreach ($lines as $id => $line) {
            $id = (string) $id;

            if ($states->get($id) === 'logged_in') {
                if ($line['alerted']) {
                    $back[] = "Line {$id}: connected again (it was down since {$line['down_since']}).";
                }
                $after[$id] = $healthy;

                // Keep "alerted" until the email below has gone out.
                $lines[$id] = $line['alerted'] ? $line : $healthy;

                continue;
            }

            $line['misses']++;
            $line['down_since'] ??= now('Africa/Cairo')->format('Y-m-d H:i').' (Cairo)';
            $lines[$id] = $after[$id] = $line;

            if (! $line['alerted'] && $line['misses'] >= self::CHECKS_BEFORE_ALERT) {
                $reason = match (true) {
                    ! $reachable => 'the WhatsApp gateway is not answering',
                    ! $states->has($id) => 'it was removed from the gateway',
                    default => 'disconnected from WhatsApp',
                };
                $down[] = "Line {$id}: {$reason}, first seen down {$line['down_since']}.";
                $after[$id]['alerted'] = true;

                // A deleted line is reported once, then no longer watched.
                if ($reachable && ! $states->has($id) && $id !== $default) {
                    unset($after[$id]);
                }
            }
        }

        // Saved before sending: if the email fails, the next run tries again.
        Cache::forever(self::CACHE_KEY, $lines);

        if ($down || $back) {
            Mail::to($to)->send(new OpsAlertMail($this->subject($down, $back), $this->body($down, $back)));
        }

        Cache::forever(self::CACHE_KEY, $after);
        $this->info(count($down).' line(s) reported down, '.count($back).' back, '.count($after).' watched.');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $down
     * @param  list<string>  $back
     */
    private function subject(array $down, array $back): string
    {
        return implode(', ', array_filter([
            $down ? count($down).' WhatsApp line(s) DOWN' : null,
            $back ? count($back).' WhatsApp line(s) back' : null,
        ]));
    }

    /**
     * @param  list<string>  $down
     * @param  list<string>  $back
     */
    private function body(array $down, array $back): string
    {
        $text = [...$down, ...$back];

        if ($down) {
            array_push(
                $text,
                '',
                'While a line is down it gets no messages, and the auto-reply and broadcasts from it do not work.',
                '',
                'What to do:',
                '1. Open the WhatsApp devices page in the admin and press Reconnect for that line.',
                '2. If it stays down, look at the gateway log on the server before deleting or logging out the line:',
                '     docker logs --since 1h naegypt_whatsapp',
                '   "Client outdated (405)" means the gateway needs a newer version (docker-compose.whatsapp.yml).',
            );
        }

        return implode("\n", $text);
    }
}
