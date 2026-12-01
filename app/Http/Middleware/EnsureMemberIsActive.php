<?php

namespace App\Http\Middleware;

use App\Exceptions\MemberLockedOut;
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

        if ($member->status->signInRefusal() === null) {
            return $next($request);
        }

        $member->currentAccessToken()->delete();

        throw new MemberLockedOut($member);
    }
}
