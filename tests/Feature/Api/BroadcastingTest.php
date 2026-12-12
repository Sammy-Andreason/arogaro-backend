<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Channel authorization runs on the `reverb` connection with test keys: the `null` driver used by the rest of the
 * suite authorizes every channel. The signature is computed locally, so no WebSocket server is reached.
 */
class BroadcastingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '100001',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        ]);

        require base_path('routes/channels.php');
    }

    private function authorize(User $member, string $channel, ?string $token = null): TestResponse
    {
        return $this->withToken($token ?? $this->tokenFor($member))
            ->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
    }

    public function test_channels_are_authorized_by_the_reverb_driver(): void
    {
        $this->assertSame('reverb', Broadcast::getDefaultDriver());
        $this->assertInstanceOf(PusherBroadcaster::class, Broadcast::driver());
        $this->assertNotInstanceOf(NullBroadcaster::class, Broadcast::driver());
    }

    public function test_a_member_can_authorize_their_own_channel(): void
    {
        $member = User::factory()->create();

        $this->authorize($member, "private-members.{$member->id}")->assertOk()->assertJsonStructure(['auth']);
    }

    public function test_a_member_cannot_authorize_another_members_channel(): void
    {
        [$member, $other] = User::factory()->count(2)->create()->all();

        $this->authorize($member, "private-members.{$other->id}")->assertForbidden();
    }

    public function test_a_revoked_token_cannot_authorize(): void
    {
        $member = User::factory()->create();
        $token = $this->tokenFor($member);
        $member->tokens()->delete();

        $this->authorize($member, "private-members.{$member->id}", $token)->assertUnauthorized();
    }

    public function test_a_banned_member_cannot_authorize(): void
    {
        $member = User::factory()->banned()->create();

        $this->authorize($member, "private-members.{$member->id}")->assertForbidden();
    }
}
