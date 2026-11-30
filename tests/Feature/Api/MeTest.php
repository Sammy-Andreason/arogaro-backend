<?php

namespace Tests\Feature\Api;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function bearer(User $member): array
    {
        return ['Authorization' => 'Bearer '.$member->createToken('test')->plainTextToken];
    }

    public function test_requires_token(): void
    {
        $this->getJson(route('me.show'))->assertUnauthorized();
    }

    public function test_returns_current_member(): void
    {
        $member = User::factory()->create(['first_name' => 'Tshering']);

        $this->getJson(route('me.show'), $this->bearer($member))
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
        $headers = $this->bearer($member);
        $member->forceFill(['status' => AccountStatus::Suspended])->save();

        $this->getJson(route('me.show'), $headers)
            ->assertForbidden()
            ->assertExactJson(['message' => 'This account is suspended.', 'status' => 'suspended']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_records_last_active_at_at_most_every_five_minutes(): void
    {
        $this->travelTo(now()->startOfSecond());
        $member = User::factory()->create();
        $headers = $this->bearer($member);
        $updatedAt = $member->fresh()->updated_at;

        $this->getJson(route('me.show'), $headers)->assertOk();
        $first = $member->fresh()->last_active_at;
        $this->assertEquals(now(), $first);

        $this->travel(2)->minutes();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('me.show'), $headers)->assertOk();
        $this->assertEquals($first, $member->fresh()->last_active_at);

        $this->travel(4)->minutes();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('me.show'), $headers)->assertOk();
        $this->assertEquals(now(), $member->fresh()->last_active_at);

        $this->assertEquals($updatedAt, $member->fresh()->updated_at);
    }
}
