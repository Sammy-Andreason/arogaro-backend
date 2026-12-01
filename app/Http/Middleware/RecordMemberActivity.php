<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordMemberActivity
{
    /**
     * Stamp `last_active_at` at most every five minutes. The condition lives in SQL so concurrent requests cannot cause
     * extra writes (the loaded model only skips the query when it is clearly fresh), and a raw query leaves `updated_at` alone.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();

        if ($member->last_active_at?->gt(now()->subMinutes(5))) {
            return $next($request);
        }

        User::query()->toBase()
            ->where('id', $member->id)
            ->where(fn ($query) => $query->whereNull('last_active_at')->orWhere('last_active_at', '<', now()->subMinutes(5)))
            ->update(['last_active_at' => now()]);

        return $next($request);
    }
}
