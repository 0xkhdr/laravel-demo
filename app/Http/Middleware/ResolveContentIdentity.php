<?php

namespace App\Http\Middleware;

use App\Models\GuestIdentity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveContentIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($user = $request->user('sanctum')) {
            $request->attributes->set('content_identity', $user);

            return $next($request);
        }

        $token = $request->header('X-Guest-Token');
        $identity = $token
            ? GuestIdentity::query()->where('token_hash', hash('sha256', $token))->whereNull('claimed_at')->first()
            : null;

        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $request->attributes->set('content_identity', $identity);

        return $next($request);
    }
}
