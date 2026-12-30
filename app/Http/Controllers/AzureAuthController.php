<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OneDriveSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Socialite;

class AzureAuthController extends Controller
{
    public function redirectToAzure(Request $request)
    {
        if ($request->has('mobile')) {
            session(['mobile_auth_redirect' => true]);
        } else {
            session()->forget('mobile_auth_redirect');
        }

        return Socialite::driver('azure')
            ->stateless()
            ->with(['tenant' => config('services.azure.tenant')])
            ->redirect()
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0');
    }

    public function handleAzureCallback(Request $request)
    {
        $state = (string) $request->query('state', '');
        if (str_starts_with($state, 'onedrive_rclone_')) {
            $userId = Cache::pull('onedrive_oauth_state_'.$state);
            if ($userId && $request->filled('code')) {
                $user = User::find($userId);
                if ($user) {
                    Auth::login($user);
                }
                $syncService = app(OneDriveSyncService::class);
                $res = $syncService->completeMicrosoftOAuthCode((string) $request->query('code'));
                if (! empty($res['success'])) {
                    exec('php '.escapeshellarg(base_path('artisan')).' onedrive:sync-archives --force-resync > /dev/null 2>&1 &');

                    return redirect()->route('committee-reports.archive')->with('success', __('messages.sync_completed_success'));
                }

                return redirect()->route('committee-reports.archive')->with('error', $res['error'] ?? __('messages.sync_onedrive_error'));
            }
        }

        // If user is already authenticated (e.g. back button, refreshed callback), take them straight to dashboard
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        try {
            $azureUser = Socialite::driver('azure')->stateless()->user();
        } catch (\Throwable $e) {
            Log::warning('Azure OAuth callback failed: '.$e->getMessage());

            if (Auth::check()) {
                return redirect()->route('dashboard');
            }

            return redirect()->route('frontend.home')->with('error', __('messages.auth_failed_retry'));
        }

        $email = $azureUser->getEmail();
        $name = $azureUser->getName();

        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $name]
        );

        if ($user->isDeactivated()) {
            if (session()->pull('mobile_auth_redirect')) {
                return redirect('naegypt://auth-callback?error=account_deactivated');
            }

            return redirect()->route('frontend.home')->with('account_notice', __('access.account_deactivated'));
        }

        Auth::login($user);

        $user->update(['last_login_at' => now()]);

        if (session('mobile_auth_redirect')) {
            session()->forget('mobile_auth_redirect');
            $token = $user->createToken('mobile-app')->plainTextToken;

            return redirect('naegypt://auth-callback?token='.urlencode($token));
        }

        return redirect()->route('dashboard');
    }

    public function logout()
    {
        Auth::logout();

        // Microsoft logout URL with redirect back to dashboard
        $logoutUrl = 'https://login.microsoftonline.com/478baa9e-715e-47cb-adb3-60cd287349ca/oauth2/v2.0/logout';

        return redirect($logoutUrl.'?post_logout_redirect_uri='.urlencode(route('frontend.home')));
    }
}
