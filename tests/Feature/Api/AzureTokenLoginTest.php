<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class AzureTokenLoginTest extends TestCase
{
    use RefreshDatabase;

    private const OUR_TENANT = '11111111-1111-1111-1111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.azure.tenant', self::OUR_TENANT);

        $azureUser = Mockery::mock('Laravel\Socialite\Two\User');
        $azureUser->shouldReceive('getEmail')->andReturn('member@egyptna.org');
        $azureUser->shouldReceive('getName')->andReturn('Member');

        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('userFromToken')->andReturn($azureUser);
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);
    }

    private function token(string $tenantId): string
    {
        $encode = fn (array $data) => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

        return $encode(['typ' => 'JWT', 'alg' => 'RS256']).'.'.$encode(['tid' => $tenantId]).'.signature';
    }

    public function test_token_from_our_tenant_logs_in(): void
    {
        $this->postJson('/api/v1/auth/azure/login', ['access_token' => $this->token(self::OUR_TENANT)])
            ->assertOk()
            ->assertJsonStructure(['user', 'token']);
    }

    public function test_token_from_another_tenant_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/azure/login', ['access_token' => $this->token('22222222-2222-2222-2222-222222222222')])
            ->assertStatus(401);

        $this->assertDatabaseMissing('users', ['email' => 'member@egyptna.org']);
    }

    public function test_opaque_token_without_tenant_claim_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/azure/login', ['access_token' => 'not-a-jwt'])
            ->assertStatus(401);
    }
}
