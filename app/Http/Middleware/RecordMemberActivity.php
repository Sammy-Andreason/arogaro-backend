<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordMemberActivity
{
    /**
     * Stamp `last_active_at` at most every five minutes. The condition lives in SQL so a cached user model cannot cause
     * extra writes, and a raw query leaves `updated_at` alone.
     */
    public function handle(Request $request, Closure $next): Response
    {
        User::query()->toBase()
            ->where('id', $request->user()->id)
            ->where(fn ($query) => $query->whereNull('last_active_at')->orWhere('last_active_at', '<', now()->subMinutes(5)))
            ->update(['last_active_at' => now()]);

        return $next($request);
    }
}
