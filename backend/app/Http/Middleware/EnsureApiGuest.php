<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Keep the existing web/Sanctum session; APIs must never redirect to an HTML page. */
class EnsureApiGuest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->check()) {
            return response()->json(['message' => 'You are already signed in. Log out before switching accounts.'], 409);
        }

        return $next($request);
    }
}
