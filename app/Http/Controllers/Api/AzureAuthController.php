<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class AzureAuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'access_token' => 'required|string',
        ]);

        try {
            // Get user from Azure via provided access token
            $azureUser = Socialite::driver('azure')->userFromToken($request->access_token);
        } catch (\Exception $e) {
            return response()->json([
                'message' => __('errors.invalid_azure_token'),
                'code' => 'unauthenticated',
                'errors' => null,
            ], 401);
        }

        // Graph accepts tokens from any Azure tenant, and another tenant can
        // claim any email address. Only accept tokens issued by our tenant.
        $expectedTenant = (string) config('services.azure.tenant');
        if ($expectedTenant !== '' && ! hash_equals(strtolower($expectedTenant), strtolower((string) $this->tokenTenantId($request->access_token)))) {
            return response()->json([
                'message' => __('errors.invalid_azure_token'),
                'code' => 'unauthenticated',
                'errors' => null,
            ], 401);
        }

        $email = $azureUser->getEmail();
        if (! $email) {
            return response()->json([
                'message' => __('errors.azure_email_missing'),
                'code' => 'azure_email_missing',
                'errors' => null,
            ], 400);
        }

        // Find or create user
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $azureUser->getName(),
                'password' => bcrypt(Str::random(16)),
            ]
        );

        if ($user->isDeactivated()) {
            return response()->json([
                'message' => __('access.account_deactivated'),
                'code' => 'account_deactivated',
                'errors' => null,
            ], 403);
        }

        $user->update(['last_login_at' => now()]);

        // Issue Sanctum token
        $token = $user->createToken('mobile-app')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ]);
    }

    /**
     * Read the tenant ID ("tid") claim from an Azure access token.
     *
     * The signature is not checked here: Microsoft Graph has already accepted
     * the token, so its claims are genuine.
     */
    private function tokenTenantId(string $accessToken): ?string
    {
        $parts = explode('.', $accessToken);
        if (count($parts) !== 3) {
            return null;
        }

        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);

        return is_array($payload) && is_string($payload['tid'] ?? null) ? $payload['tid'] : null;
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        return response()->noContent();
    }
}
