<?php

namespace Tests\Feature\Api;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $member): string
    {
        return $member->createToken('test')->plainTextToken;
    }

    public function test_requires_token(): void
    {
        $this->getJson(route('me.show'))->assertUnauthorized();
    }

    public function test_returns_current_member(): void
    {
        $member = User::factory()->create(['first_name' => 'Tshering']);

        $this->withToken($this->tokenFor($member))->getJson(route('me.show'))
            ->assertOk()
            ->assertJsonPath('data.id', $member->id)
            ->assertJsonPath('data.phone', $member->phone)
            ->assertJsonPath('data.first_name', 'Tshering')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.onboarded', $member->isOnboarded())
            ->assertJsonPath('data.verified', $member->isVerified());
    }

    public function test_token_of_suspended_member_is_refused_and_revoked(): void
    {
        $member = User::factory()->create();
        $token = $this->tokenFor($member);
        $member->forceFill(['status' => AccountStatus::Suspended])->save();

        $this->withToken($token)->getJson(route('me.show'))
            ->assertForbidden()
            ->assertExactJson(['message' => 'This account is suspended.', 'status' => 'suspended']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_refusing_a_locked_out_member_is_not_reported(): void
    {
        Exceptions::fake();
        $member = User::factory()->create();
        $token = $this->tokenFor($member);
        $member->forceFill(['status' => AccountStatus::Banned])->save();

        $this->withToken($token)->getJson(route('me.show'))->assertForbidden();

        Exceptions::assertNothingReported();
    }

    public function test_records_last_active_at_at_most_every_five_minutes(): void
    {
        $this->travelTo(now()->startOfSecond());
        $member = User::factory()->create();
        $token = $this->tokenFor($member);
        $updatedAt = $member->fresh()->updated_at;

        $this->withToken($token)->getJson(route('me.show'))->assertOk();
        $first = $member->fresh()->last_active_at;
        $this->assertEquals(now(), $first);

        $this->travel(2)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('me.show'))->assertOk();
        $this->assertEquals($first, $member->fresh()->last_active_at);

        $this->travel(4)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('me.show'))->assertOk();
        $this->assertEquals(now(), $member->fresh()->last_active_at);

        $this->assertEquals($updatedAt, $member->fresh()->updated_at);
    }
}
