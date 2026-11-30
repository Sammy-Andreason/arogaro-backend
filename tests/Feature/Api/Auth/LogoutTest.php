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

        $this->postJson(route('auth.logout'), [], ['Authorization' => 'Bearer '.$first])->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->getJson(route('me.show'), ['Authorization' => 'Bearer '.$first])->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->getJson(route('me.show'), ['Authorization' => 'Bearer '.$second])->assertOk();
    }
}
