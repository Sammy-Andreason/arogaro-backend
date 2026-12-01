<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * A fresh API token for the member, for `withToken()`.
     */
    protected function tokenFor(User $member): string
    {
        return $member->createToken('test')->plainTextToken;
    }
}
