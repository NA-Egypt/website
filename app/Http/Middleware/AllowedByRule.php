<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccessRules;
use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;

/** Guards a route with one of the rules in App\Services\AccessRules: `access:use the helpline`. */
class AllowedByRule
{
    public function handle(Request $request, Closure $next, string $rule): Response
    {
        $user = $request->user();

        // The same refusal as the role and permission middleware.
        if (! $user instanceof User) {
            throw UnauthorizedException::notLoggedIn();
        }
        if (! AccessRules::allows($user, $rule)) {
            throw new UnauthorizedException(403, __('errors.forbidden'));
        }

        return $next($request);
    }
}
