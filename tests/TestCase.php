<?php

namespace Tests;

use App\Models\Interest;
use App\Models\Photo;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * A fresh API token for the member, for `withToken()`.
     */
    protected function tokenFor(User $member): string
    {
        return $member->createToken('test')->plainTextToken;
    }

    /**
     * Match the viewer with a new member who has one approved photo and one interest.
     */
    protected function matchWithNewMember(User $viewer, ?User $member = null): UserMatch
    {
        $member ??= User::factory()->create();
        Photo::factory()->approved()->for($member)->create();
        $member->interests()->attach(Interest::factory()->create());

        return UserMatch::factory()->create(['user_one_id' => $viewer->id, 'user_two_id' => $member->id]);
    }

    /**
     * How many database queries run during the callback.
     */
    protected function queriesDuring(callable $callback): int
    {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $callback();

        return $queries;
    }
}
