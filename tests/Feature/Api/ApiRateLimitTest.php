<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_responses_carry_rate_limit_headers(): void
    {
        $this->getJson(route('api.v1.jft'))
            ->assertHeader('X-RateLimit-Limit', 180);
    }

    public function test_azure_login_is_limited_to_ten_attempts_per_minute(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/azure/login', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/azure/login', [])->assertStatus(429);
    }

    public function test_whatsapp_webhook_is_not_throttled(): void
    {
        Queue::fake();

        for ($i = 0; $i < 200; $i++) {
            $this->postJson(route('api.v1.whatsapp.webhook'), ['event' => 'presence'])
                ->assertStatus(200);
        }
    }
}
