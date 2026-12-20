<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppBroadcast;
use App\Models\WhatsAppBroadcastLog;
use App\Models\WhatsAppSubscriber;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class WhatsAppBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_artisan_command_dispatches_broadcast_job(): void
    {
        Queue::fake();

        WhatsAppSubscriber::create([
            'jid' => '201011111111@s.whatsapp.net',
            'phone' => '201011111111',
            'channel' => 'jft',
            'is_active' => true,
        ]);

        $this->artisan('whatsapp:broadcast-jft')
            ->assertExitCode(0);

        $log = WhatsAppBroadcastLog::where('channel', 'jft')->first();
        $this->assertNotNull($log);
        $this->assertSame('processing', $log->status);
        $this->assertSame(1, $log->total_recipients);
        $messageText = $log->metadata['message_text'] ?? '';
        $this->assertStringContainsString('رسالة لليوم فقط', $messageText);
        $this->assertStringNotContainsString('رسالة فقط لليوم', $messageText);
        $this->assertStringNotContainsString('تذكرة اليوم', $messageText);

        Queue::assertPushed(SendWhatsAppBroadcast::class, function ($job) use ($log) {
            return $job->broadcastLogId === $log->id;
        });
    }

    public function test_artisan_command_skips_duplicate_same_day_broadcast_unless_forced(): void
    {
        Queue::fake();

        WhatsAppSubscriber::create([
            'jid' => '201011111111@s.whatsapp.net',
            'phone' => '201011111111',
            'channel' => 'jft',
            'is_active' => true,
        ]);

        $this->artisan('whatsapp:broadcast-jft')->assertExitCode(0);
        $this->assertSame(1, WhatsAppBroadcastLog::where('channel', 'jft')->count());
        Queue::assertPushed(SendWhatsAppBroadcast::class, 1);

        // Second run on the same day should skip
        $this->artisan('whatsapp:broadcast-jft')->assertExitCode(0);
        $this->assertSame(1, WhatsAppBroadcastLog::where('channel', 'jft')->count());
        Queue::assertPushed(SendWhatsAppBroadcast::class, 1);

        // --force should override the guard
        $this->artisan('whatsapp:broadcast-jft --force')->assertExitCode(0);
        $this->assertSame(2, WhatsAppBroadcastLog::where('channel', 'jft')->count());
        Queue::assertPushed(SendWhatsAppBroadcast::class, 2);
    }

    public function test_broadcast_job_chains_single_step_per_active_subscriber(): void
    {
        Queue::fake();

        $mockClient = Mockery::mock(WhatsAppClient::class);
        $mockClient->shouldReceive('getDeviceStatus')->once()->andReturn([
            'success' => true,
            'connected' => true,
        ]);
        $mockClient->shouldReceive('sendTextMessage')->twice()->andReturn([
            'success' => true,
            'data' => ['results' => ['message_id' => 'BROADCAST_MSG_1']],
        ]);
        $this->app->instance(WhatsAppClient::class, $mockClient);

        // Active subscribers
        WhatsAppSubscriber::create([
            'jid' => '201011111111@s.whatsapp.net',
            'phone' => '201011111111',
            'channel' => 'jft',
            'is_active' => true,
        ]);
        WhatsAppSubscriber::create([
            'jid' => '201033333333@s.whatsapp.net',
            'phone' => '201033333333',
            'channel' => 'jft',
            'is_active' => true,
        ]);

        // Inactive subscriber (should not receive)
        WhatsAppSubscriber::create([
            'jid' => '201022222222@s.whatsapp.net',
            'phone' => '201022222222',
            'channel' => 'jft',
            'is_active' => false,
        ]);

        $log = SendWhatsAppBroadcast::startBroadcast('jft', 'Test Broadcast', 'Daily reading message');
        $this->assertSame(2, $log->total_recipients);
        Queue::assertPushed(SendWhatsAppBroadcast::class, 1);

        // Step 0
        $job = new SendWhatsAppBroadcast($log->id);
        $job->handle($mockClient);

        $log->refresh();
        $this->assertSame('processing', $log->status);
        $this->assertSame(1, $log->successful_count);
        $this->assertSame(1, $log->metadata['current_index']);
        Queue::assertPushed(SendWhatsAppBroadcast::class, 2);

        // Step 1 (final)
        $job = new SendWhatsAppBroadcast($log->id);
        $job->handle($mockClient);

        $log->refresh();
        $this->assertSame('completed', $log->status);
        $this->assertSame(2, $log->successful_count);
        $this->assertNotNull($log->completed_at);
        // No additional job dispatched after final step
        Queue::assertPushed(SendWhatsAppBroadcast::class, 2);

        $this->assertDatabaseHas('whatsapp_messages', [
            'direction' => 'outgoing',
            'category' => 'broadcast',
            'body' => 'Daily reading message',
        ]);
    }

    public function test_broadcast_job_pauses_when_device_disconnected(): void
    {
        Queue::fake();

        $mockClient = Mockery::mock(WhatsAppClient::class);
        $mockClient->shouldReceive('getDeviceStatus')->once()->andReturn([
            'success' => true,
            'connected' => false,
        ]);
        $mockClient->shouldNotReceive('sendTextMessage');
        $this->app->instance(WhatsAppClient::class, $mockClient);

        WhatsAppSubscriber::create([
            'jid' => '201011111111@s.whatsapp.net',
            'phone' => '201011111111',
            'channel' => 'jft',
            'is_active' => true,
        ]);

        $log = SendWhatsAppBroadcast::startBroadcast('jft', 'Disconnected Broadcast', 'Daily reading');
        $job = new SendWhatsAppBroadcast($log->id);
        $job->handle($mockClient);

        $this->assertDatabaseHas('whatsapp_broadcast_logs', [
            'id' => $log->id,
            'channel' => 'jft',
            'title' => 'Disconnected Broadcast',
            'status' => 'paused',
            'successful_count' => 0,
            'failed_count' => 0,
        ]);
    }

    public function test_broadcast_job_triggers_circuit_breaker_on_invalid_wa_cli(): void
    {
        Queue::fake();

        $mockClient = Mockery::mock(WhatsAppClient::class);
        $mockClient->shouldReceive('getDeviceStatus')->once()->andReturn([
            'success' => true,
            'connected' => true,
        ]);
        $mockClient->shouldReceive('sendTextMessage')->once()->andReturn([
            'success' => false,
            'status' => 500,
            'error' => '{"code":"INVALID_WA_CLI","message":"your WhatsApp CLI is invalid or empty"}',
        ]);
        $this->app->instance(WhatsAppClient::class, $mockClient);

        WhatsAppSubscriber::create([
            'jid' => '201011111111@s.whatsapp.net',
            'phone' => '201011111111',
            'channel' => 'jft',
            'is_active' => true,
        ]);
        WhatsAppSubscriber::create([
            'jid' => '201033333333@s.whatsapp.net',
            'phone' => '201033333333',
            'channel' => 'jft',
            'is_active' => true,
        ]);

        $log = SendWhatsAppBroadcast::startBroadcast('jft', 'Circuit Breaker Broadcast', 'Daily reading');
        $job = new SendWhatsAppBroadcast($log->id);
        $job->handle($mockClient);

        // Only the initial dispatch happened; no follow-up step was queued after circuit breaker
        Queue::assertPushed(SendWhatsAppBroadcast::class, 1);

        $this->assertDatabaseHas('whatsapp_broadcast_logs', [
            'id' => $log->id,
            'channel' => 'jft',
            'title' => 'Circuit Breaker Broadcast',
            'status' => 'paused',
            'successful_count' => 0,
            'failed_count' => 1,
        ]);
    }
}
