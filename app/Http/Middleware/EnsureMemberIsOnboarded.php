<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMemberIsOnboarded
{
    /**
     * Refuse a member who has not finished onboarding, before anything else on the route runs.
     */
    public function handle(Request $request, Closure $next): Response|JsonResponse
    {
        if (! $request->user()->isOnboarded()) {
            return response()->json(['message' => 'Finish your profile to see matches.'], 409);
        }

        return $next($request);
    }
}
