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
            // A token that is expired, revoked or simply not one of ours must leave the caller a
            // guest, never turn the request into a server error: the site keeps its token in the
            // browser and a stale one is an ordinary thing to receive.
            try {
                $user = auth('sanctum')->user();
                if ($user) {
                    auth()->setUser($user);
                }
            } catch (\Throwable $e) {
                // stay a guest
            }
        }

        return $next($request);
    }
}
