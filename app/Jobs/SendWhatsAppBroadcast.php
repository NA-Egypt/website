<?php

namespace App\Jobs;

use App\Models\WhatsAppBroadcastLog;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppSubscriber;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendWhatsAppBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $broadcastLogId;

    /**
     * Set max attempts to 1 to prevent automatic re-queueing of the same step.
     */
    public int $tries = 1;

    /**
     * Timeout for each single-recipient step (well below the 90-second queue retry_after limit).
     */
    public int $timeout = 60;

    /**
     * Create a new single-step broadcast job instance.
     */
    public function __construct(int $broadcastLogId)
    {
        $this->broadcastLogId = $broadcastLogId;
    }

    /**
     * Snapshot active subscribers into a WhatsAppBroadcastLog and dispatch step 0.
     */
    public static function startBroadcast(
        string $channel,
        string $title,
        string $messageText,
        ?int $dispatchedByUserId = null
    ): WhatsAppBroadcastLog {
        $isDev = (bool) config('whatsapp.dev_mode', false);

        $query = WhatsAppSubscriber::active()->channel($channel);
        if ($isDev) {
            $query->where('is_dev_subscriber', true);
        }

        $recipients = $query->orderBy('id')->get(['jid', 'phone', 'name'])
            ->map(fn (WhatsAppSubscriber $sub) => [
                'jid' => $sub->jid,
                'phone' => $sub->phone,
                'name' => $sub->name,
            ])
            ->values()
            ->all();

        $totalCount = count($recipients);

        $log = WhatsAppBroadcastLog::create([
            'channel' => $channel,
            'title' => $title,
            'total_recipients' => $totalCount,
            'successful_count' => 0,
            'failed_count' => 0,
            'status' => $totalCount === 0 ? 'completed' : 'processing',
            'is_dev_broadcast' => $isDev,
            'dispatched_by' => $dispatchedByUserId,
            'completed_at' => $totalCount === 0 ? Carbon::now() : null,
            'metadata' => [
                'message_text' => $messageText,
                'recipients' => $recipients,
                'current_index' => 0,
            ],
        ]);

        if ($totalCount === 0) {
            Log::info("[SendWhatsAppBroadcast] No active subscribers found for channel: {$channel}");

            return $log;
        }

        self::dispatch($log->id);

        return $log;
    }

    /**
     * Execute a single recipient step and schedule the next one with anti-ban delay.
     */
    public function handle(WhatsAppClient $client): void
    {
        $log = WhatsAppBroadcastLog::find($this->broadcastLogId);
        if (! $log) {
            Log::error("[SendWhatsAppBroadcast] Broadcast log #{$this->broadcastLogId} not found.");

            return;
        }

        if (in_array($log->status, ['cancelled', 'completed', 'paused', 'failed'], true)) {
            return;
        }

        $meta = $log->metadata ?? [];
        $recipients = $meta['recipients'] ?? [];
        $messageText = (string) ($meta['message_text'] ?? '');
        $currentIndex = (int) ($meta['current_index'] ?? 0);
        $total = count($recipients);

        if ($currentIndex >= $total) {
            $log->update([
                'status' => 'completed',
                'completed_at' => Carbon::now(),
            ]);
            Log::info("[SendWhatsAppBroadcast] Completed broadcast '{$log->title}': {$log->successful_count} sent, {$log->failed_count} failed.");

            return;
        }

        // Pre-flight device connection check on step 0
        if ($currentIndex === 0) {
            $deviceStatus = $client->getDeviceStatus();
            if (! ($deviceStatus['connected'] ?? false)) {
                $errorMsg = 'WhatsApp device is disconnected ('.config('whatsapp.device_id', 'default').'). Broadcast paused.';
                $meta['last_error'] = $errorMsg;
                $log->update([
                    'status' => 'paused',
                    'metadata' => $meta,
                ]);
                Log::warning("[SendWhatsAppBroadcast] {$errorMsg}");

                return;
            }
        }

        $recipient = $recipients[$currentIndex];
        $res = $client->sendTextMessage($recipient['jid'], $messageText);

        $status = ($res['success'] ?? false) ? 'sent' : 'failed';
        $successCount = $log->successful_count + ($status === 'sent' ? 1 : 0);
        $failedCount = $log->failed_count + ($status === 'failed' ? 1 : 0);

        // Log outbound broadcast message under the conversation
        $conversation = WhatsAppConversation::firstOrCreate(
            ['jid' => $recipient['jid']],
            [
                'phone' => $recipient['phone'] ?? null,
                'name' => $recipient['name'] ?? null,
                'is_dev_test' => (bool) $log->is_dev_broadcast,
                'last_interaction_at' => Carbon::now(),
            ]
        );

        WhatsAppMessage::create([
            'conversation_id' => $conversation->id,
            'message_id' => $res['data']['results']['message_id'] ?? null,
            'direction' => 'outgoing',
            'sender_type' => 'bot',
            'category' => 'broadcast',
            'message_type' => 'text',
            'body' => $messageText,
            'status' => $status,
            'user_id' => $log->dispatched_by,
            'raw_payload' => $res,
        ]);

        $nextIndex = $currentIndex + 1;
        $meta['current_index'] = $nextIndex;

        // Circuit-breaker on disconnected WhatsApp client
        if ($status === 'failed') {
            $errorStr = (string) ($res['error'] ?? '');
            if (
                str_contains($errorStr, 'INVALID_WA_CLI')
                || stripos($errorStr, 'not logged in') !== false
                || stripos($errorStr, 'disconnected') !== false
            ) {
                $meta['last_error'] = $errorStr;
                $log->update([
                    'status' => 'paused',
                    'successful_count' => $successCount,
                    'failed_count' => $failedCount,
                    'metadata' => $meta,
                ]);
                Log::error("[SendWhatsAppBroadcast] Circuit-breaker triggered for '{$log->title}': {$errorStr}");

                return;
            }
        }

        if ($nextIndex >= $total) {
            $log->update([
                'status' => 'completed',
                'successful_count' => $successCount,
                'failed_count' => $failedCount,
                'completed_at' => Carbon::now(),
                'metadata' => $meta,
            ]);
            Log::info("[SendWhatsAppBroadcast] Completed broadcast '{$log->title}': {$successCount} sent, {$failedCount} failed.");

            return;
        }

        $log->update([
            'successful_count' => $successCount,
            'failed_count' => $failedCount,
            'metadata' => $meta,
        ]);

        $minDelay = (int) config('whatsapp.broadcast_delay_min_seconds', 2);
        $maxDelay = max($minDelay, (int) config('whatsapp.broadcast_delay_max_seconds', 5));
        $jitterSeconds = random_int($minDelay, $maxDelay);

        self::dispatch($log->id)->delay(Carbon::now()->addSeconds($jitterSeconds));
    }
}
