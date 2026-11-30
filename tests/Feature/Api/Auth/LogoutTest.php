<?php

namespace Tests\Feature\Api\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_revokes_only_the_current_token(): void
    {
        $member = User::factory()->create();
        $first = $member->createToken('first')->plainTextToken;
        $second = $member->createToken('second')->plainTextToken;

        $this->withToken($first)->postJson(route('auth.logout'))->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->withToken($first)->getJson(route('me.show'))->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($second)->getJson(route('me.show'))->assertOk();
    }
}
