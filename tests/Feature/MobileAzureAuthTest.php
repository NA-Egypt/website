<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class MobileAzureAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirect_for_mobile_stores_session_and_redirects()
    {
        $response = $this->get('/auth/azure/redirect?redirect_uri=naegypt://auth-callback');

        $response->assertSessionHas('mobile_redirect_uri', 'naegypt://auth-callback');
        $response->assertRedirect();
    }

    public function test_redirect_for_mobile_rejects_unlisted_redirect_uri()
    {
        $this->get('/auth/azure/redirect?redirect_uri='.urlencode('https://attacker.example/steal'))
            ->assertStatus(400)
            ->assertSessionMissing('mobile_redirect_uri');
    }

    public function test_callback_never_sends_token_to_unlisted_uri_from_session()
    {
        $abstractUser = Mockery::mock('Laravel\Socialite\Two\User');
        $abstractUser->shouldReceive('getEmail')->andReturn('servant@egyptna.org');
        $abstractUser->shouldReceive('getName')->andReturn('Servant User');
        $abstractUser->shouldReceive('getUser')->andReturn([]);

        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($abstractUser);
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);

        $target = $this->withSession(['mobile_redirect_uri' => 'https://attacker.example/steal'])
            ->get('/auth/azure/callback')
            ->headers->get('Location');

        $this->assertStringStartsWith('naegypt://auth-callback?', $target);
    }

    public function test_callback_without_email_does_not_fall_back_to_shared_account()
    {
        $abstractUser = Mockery::mock('Laravel\Socialite\Two\User');
        $abstractUser->shouldReceive('getEmail')->andReturn(null);
        $abstractUser->shouldReceive('getName')->andReturn('No Email');
        $abstractUser->shouldReceive('getUser')->andReturn([]);

        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($abstractUser);
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);

        $target = $this->withSession(['mobile_redirect_uri' => 'naegypt://auth-callback'])
            ->get('/auth/azure/callback')
            ->headers->get('Location');

        $this->assertSame('naegypt://auth-callback?error=azure_email_missing', $target);
        $this->assertDatabaseMissing('users', ['email' => 'servant@egyptna.org']);
    }

    public function test_handle_callback_for_mobile_creates_user_and_redirects_with_token_and_user_data()
    {
        $abstractUser = Mockery::mock('Laravel\Socialite\Two\User');
        $abstractUser->shouldReceive('getEmail')->andReturn('servant@egyptna.org');
        $abstractUser->shouldReceive('getName')->andReturn('Servant User');
        $abstractUser->shouldReceive('getUser')->andReturn([]);

        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($abstractUser);

        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);

        $response = $this->withSession(['mobile_redirect_uri' => 'naegypt://auth-callback'])
            ->get('/auth/azure/callback');

        $this->assertDatabaseHas('users', [
            'email' => 'servant@egyptna.org',
            'name' => 'Servant User',
        ]);

        $user = User::where('email', 'servant@egyptna.org')->first();
        $this->assertNotNull($user);

        $response->assertRedirect();
        $targetUrl = $response->headers->get('Location');
        
        $this->assertStringStartsWith('naegypt://auth-callback?', $targetUrl);
        $this->assertStringContainsString('token=', $targetUrl);
        $this->assertStringContainsString('user=', $targetUrl);

        // Parse user param
        parse_str(parse_url($targetUrl, PHP_URL_QUERY), $queryParams);
        $this->assertArrayHasKey('token', $queryParams);
        $this->assertArrayHasKey('user', $queryParams);

        $userData = json_decode($queryParams['user'], true);
        $this->assertEquals($user->id, $userData['id']);
        $this->assertEquals('Servant User', $userData['name']);
        $this->assertEquals('servant@egyptna.org', $userData['email']);
    }

    public function test_handle_callback_for_mobile_handles_oauth_exception_gracefully()
    {
        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andThrow(new \Exception('AADSTS54005: OAuth2 Authorization code was already redeemed'));

        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);

        $response = $this->withSession(['mobile_redirect_uri' => 'naegypt://auth-callback'])
            ->get('/auth/azure/callback');

        $response->assertRedirect();
        $targetUrl = $response->headers->get('Location');
        $this->assertStringStartsWith('naegypt://auth-callback?', $targetUrl);
        $this->assertStringContainsString('error=invalid_grant', $targetUrl);
    }
}
