<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessIncomingWhatsAppMessage;
use App\Models\WhatsAppMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    /**
     * Handle incoming webhook requests from the WhatsApp microservice.
     */
    public function handle(Request $request): JsonResponse
    {
        if (! $this->isAuthentic($request)) {
            return response()->json([
                'message' => __('errors.unauthenticated'),
                'code' => 'unauthenticated',
                'errors' => null,
            ], 401);
        }

        $payload = $request->all();

        // Ensure payload has basic data
        if (empty($payload)) {
            return response()->json(['status' => 'ignored', 'message' => 'Empty payload'], 200);
        }

        $event = $payload['event'] ?? 'message';

        // 1. Handle delivery/read receipts (message.ack)
        if ($event === 'message.ack') {
            $inner = $payload['payload'] ?? $payload['data'] ?? $payload;
            $msgId = $inner['id'] ?? $inner['message_id'] ?? null;
            $ackStatus = $inner['status'] ?? null;

            if ($msgId && $ackStatus) {
                $statusMap = [
                    1 => 'sent',
                    2 => 'delivered',
                    3 => 'read',
                    4 => 'played',
                ];
                $newStatus = $statusMap[$ackStatus] ?? null;

                if ($newStatus) {
                    WhatsAppMessage::where('message_id', $msgId)->update(['status' => $newStatus]);
                }
            }

            return response()->json(['status' => 'acknowledged', 'event' => 'message.ack'], 200);
        }

        // 2. Ignore non-message noisy events (e.g., presence pulses, chat notifications)
        if ($event !== 'message') {
            return response()->json(['status' => 'ignored', 'event' => $event], 200);
        }

        // 3. Dispatch message processing to queue (< 50ms webhook response)
        ProcessIncomingWhatsAppMessage::dispatch($payload);

        return response()->json([
            'status' => 'queued',
            'message' => 'Incoming message queued successfully',
        ], 200);
    }

    /**
     * Verify the request came from our WhatsApp service.
     *
     * The go-whatsapp-web-multidevice service signs the raw body with
     * HMAC-SHA256 and sends it as "X-Hub-Signature-256: sha256=<hex>".
     * A plain shared secret in "X-Webhook-Secret" is also accepted.
     * Without a configured secret, requests are rejected in production.
     */
    private function isAuthentic(Request $request): bool
    {
        $secret = (string) config('whatsapp.webhook_secret');

        if ($secret === '') {
            if (app()->isProduction()) {
                Log::error('[WhatsAppWebhook] Rejected webhook: WHATSAPP_WEBHOOK_SECRET is not configured.');

                return false;
            }

            return true;
        }

        $signature = (string) $request->header('X-Hub-Signature-256', '');
        if ($signature !== '') {
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
            if (hash_equals($expected, strtolower($signature))) {
                return true;
            }
        }

        $headerSecret = (string) $request->header('X-Webhook-Secret', '');
        if ($headerSecret !== '' && hash_equals($secret, $headerSecret)) {
            return true;
        }

        Log::warning('[WhatsAppWebhook] Unauthorized webhook attempt: signature or secret mismatch.', [
            'ip' => $request->ip(),
        ]);

        return false;
    }
}
