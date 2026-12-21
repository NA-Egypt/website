<?php

namespace Tests\Feature\Api;

use App\Jobs\ProcessIncomingWhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_dispatches_queue_job_successfully(): void
    {
        Queue::fake();

        $payload = [
            'sender' => '201006979198@s.whatsapp.net',
            'phone' => '201006979198',
            'name' => 'Fellowship Member',
            'message' => 'jft',
            'message_id' => 'WAMSGID12345',
        ];

        $response = $this->postJson(route('api.v1.whatsapp.webhook'), $payload);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'queued',
            ]);

        Queue::assertPushed(ProcessIncomingWhatsAppMessage::class, function ($job) use ($payload) {
            return $job->payload['message'] === 'jft' && $job->payload['sender'] === $payload['sender'];
        });
    }

    public function test_webhook_rejects_unauthorized_requests_when_secret_configured(): void
    {
        Config::set('whatsapp.webhook_secret', 'correct_secret_token_123');

        $payload = [
            'sender' => '201006979198@s.whatsapp.net',
            'message' => 'hello',
        ];

        // Without header -> 401
        $response = $this->postJson(route('api.v1.whatsapp.webhook'), $payload);
        $response->assertStatus(401);

        // With wrong header -> 401
        $responseWrong = $this->postJson(route('api.v1.whatsapp.webhook'), $payload, [
            'X-Webhook-Secret' => 'wrong_token',
        ]);
        $responseWrong->assertStatus(401);

        // With correct header -> 200
        Queue::fake();
        $responseCorrect = $this->postJson(route('api.v1.whatsapp.webhook'), $payload, [
            'X-Webhook-Secret' => 'correct_secret_token_123',
        ]);
        $responseCorrect->assertStatus(200);
    }

    public function test_webhook_accepts_valid_hmac_signature_and_rejects_invalid_one(): void
    {
        Config::set('whatsapp.webhook_secret', 'hmac_secret_456');
        Queue::fake();

        $body = json_encode(['sender' => '201006979198@s.whatsapp.net', 'message' => 'hello']);
        $valid = 'sha256='.hash_hmac('sha256', $body, 'hmac_secret_456');
        $invalid = 'sha256='.hash_hmac('sha256', $body, 'other_secret');

        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        $url = route('api.v1.whatsapp.webhook');

        $this->call('POST', $url, [], [], [], $server + ['HTTP_X_HUB_SIGNATURE_256' => $invalid], $body)
            ->assertStatus(401);

        $this->call('POST', $url, [], [], [], $server + ['HTTP_X_HUB_SIGNATURE_256' => $valid], $body)
            ->assertStatus(200);

        Queue::assertPushed(ProcessIncomingWhatsAppMessage::class);
    }

    public function test_webhook_no_longer_accepts_secret_in_query_string(): void
    {
        Config::set('whatsapp.webhook_secret', 'correct_secret_token_123');

        $this->postJson(route('api.v1.whatsapp.webhook', ['token' => 'correct_secret_token_123']), [
            'sender' => '201006979198@s.whatsapp.net',
            'message' => 'hello',
        ])->assertStatus(401);
    }

    public function test_webhook_is_rejected_in_production_when_no_secret_configured(): void
    {
        Config::set('whatsapp.webhook_secret', '');
        $this->app['env'] = 'production';

        $this->postJson(route('api.v1.whatsapp.webhook'), [
            'sender' => '201006979198@s.whatsapp.net',
            'message' => 'hello',
        ])->assertStatus(401);
    }

    public function test_webhook_handles_message_ack_without_queueing_job(): void
    {
        Queue::fake();

        $payload = [
            'event' => 'message.ack',
            'device_id' => 'default',
            'payload' => [
                'id' => 'MSG_ACK_12345',
                'status' => 3, // read
            ],
        ];

        $response = $this->postJson(route('api.v1.whatsapp.webhook'), $payload);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'acknowledged',
                'event' => 'message.ack',
            ]);

        Queue::assertNotPushed(ProcessIncomingWhatsAppMessage::class);
    }

    public function test_webhook_ignores_presence_events_without_queueing(): void
    {
        Queue::fake();

        $payload = [
            'event' => 'presence',
            'device_id' => 'default',
            'payload' => [
                'from' => '201006979198@s.whatsapp.net',
                'presence' => 'available',
            ],
        ];

        $response = $this->postJson(route('api.v1.whatsapp.webhook'), $payload);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'ignored',
                'event' => 'presence',
            ]);

        Queue::assertNotPushed(ProcessIncomingWhatsAppMessage::class);
    }
}
