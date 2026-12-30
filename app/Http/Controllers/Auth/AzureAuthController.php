<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class AzureAuthController extends Controller
{
    private const DEFAULT_REDIRECT_URI = 'naegypt://auth-callback';

    /**
     * @return array<int, string>
     */
    private function allowedRedirectUris(): array
    {
        return (array) config('services.azure.mobile_redirect_uris', [self::DEFAULT_REDIRECT_URI]);
    }

    /**
     * Redirect mobile app users to Azure AD authorization URL.
     */
    public function redirectForMobile(Request $request)
    {
        $redirectUri = (string) $request->query('redirect_uri', self::DEFAULT_REDIRECT_URI);

        // The login token is sent to this URI, so only the app's own deep links are allowed.
        if (! in_array($redirectUri, $this->allowedRedirectUris(), true)) {
            abort(400, 'Invalid redirect_uri.');
        }

        session(['mobile_redirect_uri' => $redirectUri]);

        return Socialite::driver('azure')
            ->stateless()
            ->with(['tenant' => config('services.azure.tenant')])
            ->redirect()
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0');
    }

    /**
     * Handle callback from Azure AD for mobile authentication.
     */
    public function handleCallbackForMobile(Request $request)
    {
        $redirectUri = (string) session('mobile_redirect_uri', self::DEFAULT_REDIRECT_URI);
        session()->forget('mobile_redirect_uri');

        if (! in_array($redirectUri, $this->allowedRedirectUris(), true)) {
            $redirectUri = self::DEFAULT_REDIRECT_URI;
        }

        try {
            $azureUser = Socialite::driver('azure')->stateless()->user();
        } catch (\Throwable $e) {
            Log::warning('Mobile Azure OAuth callback failed: '.$e->getMessage());

            return redirect("{$redirectUri}?error=invalid_grant&message=".urlencode('Authorization code already redeemed or expired. Please try again.'));
        }

        $email = $azureUser->getEmail() ?: ($azureUser->getUser()['mail'] ?? $azureUser->getUser()['userPrincipalName'] ?? null);
        if (! $email) {
            return redirect("{$redirectUri}?error=azure_email_missing");
        }

        $name = $azureUser->getName() ?: 'Servant';

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => bcrypt(Str::random(16)),
            ]
        );

        if ($user->isDeactivated()) {
            return redirect("{$redirectUri}?error=account_deactivated&message=".urlencode(__('access.account_deactivated')));
        }

        $user->update(['last_login_at' => now()]);

        $token = $user->createToken('mobile-app')->plainTextToken;

        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames() : [];

        $userJson = urlencode(json_encode([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $roles,
        ]));

        return redirect("{$redirectUri}?token={$token}&user={$userJson}");
    }
}
