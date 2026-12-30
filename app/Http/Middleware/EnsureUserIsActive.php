<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the web session of an account that an admin has deactivated. API tokens
 * are checked in AppServiceProvider.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->isDeactivated()) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('access.account_deactivated'),
                'code' => 'account_deactivated',
                'errors' => null,
            ], 401);
        }

        return redirect()->route('frontend.home')->with('account_notice', __('access.account_deactivated'));
    }
}
