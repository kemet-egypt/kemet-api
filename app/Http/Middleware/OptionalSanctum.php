<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Some routes must answer a guest but behave differently for a signed-in user: the trip
// assistant quotes prices to anyone and only creates a booking when the caller is signed in,
// and the translator must know who is reading so it can apply the chat's own access rules.
// This resolves the token when one is present and never rejects the request when it is not.
class OptionalSanctum
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken()) {
            $user = auth('sanctum')->user();
            if ($user) {
                auth()->setUser($user);
            }
        }

        return $next($request);
    }
}
