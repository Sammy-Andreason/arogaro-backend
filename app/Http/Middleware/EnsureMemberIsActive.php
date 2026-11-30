<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMemberIsActive
{
    /**
     * Refuse and revoke the token of a member who is no longer active.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();
        $refusal = $member->status->signInRefusal();

        if ($refusal === null) {
            return $next($request);
        }

        $member->currentAccessToken()->delete();

        return response()->json(['message' => $refusal, 'status' => $member->status->value], 403);
    }
}
