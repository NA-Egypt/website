<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the service worker (public/sw.js) which answers were made for a visitor who is
 * not signed in. Only those may be kept on the device for offline use; without the
 * mark nothing is kept.
 */
class MarkGuestPages
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (Auth::guest()) {
            $response->headers->set('X-Guest-Page', '1');
        }

        return $response;
    }
}
