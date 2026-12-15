<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

// Reads "Authorization: Bearer <token>" and logs the request in as that user.
// If there is no token, or it is unknown or expired, the request continues as a guest;
// the controllers decide what a guest may do.
class ApiAuth
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        if ($token) {
            $row = ApiToken::where('token_hash', hash('sha256', $token))->first();
            if ($row && (! $row->expires_at || $row->expires_at->isFuture())) {
                $user = User::find($row->user_id);
                if ($user) {
                    $request->setUserResolver(fn () => $user);
                    $row->forceFill(['last_used_at' => now()])->save();
                }
            }
        }

        return $next($request);
    }
}
