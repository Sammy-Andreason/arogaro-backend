<?php

namespace Tests\Feature\Api;

use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Channel authorization runs on the `reverb` connection with test keys: the `null` driver used by the rest of the
 * suite authorizes every channel. The app boots with BROADCAST_CONNECTION=reverb, so its own boot path registers
 * `routes/channels.php` on that driver. The signature is computed locally, so no WebSocket server is reached.
 */
class BroadcastingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array<string, string>
     */
    private const array ENVIRONMENT = [
        'BROADCAST_CONNECTION' => 'reverb',
        'REVERB_APP_KEY' => 'test-key',
        'REVERB_APP_SECRET' => 'test-secret',
        'REVERB_APP_ID' => '100001',
        'REVERB_HOST' => '127.0.0.1',
    ];

    /**
     * Boot the app with the test environment, then restore the process environment so no other test class sees it.
     */
    public function createApplication(): Application
    {
        $saved = [];

        foreach (self::ENVIRONMENT as $name => $value) {
            $saved[$name] = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null, getenv($name)];
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv("{$name}={$value}");
        }

        try {
            return parent::createApplication();
        } finally {
            foreach ($saved as $name => [$server, $env, $process]) {
                $this->restore($_SERVER, $name, $server);
                $this->restore($_ENV, $name, $env);
                putenv($process === false ? $name : "{$name}={$process}");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function restore(array &$variables, string $name, mixed $value): void
    {
        if ($value === null) {
            unset($variables[$name]);
        } else {
            $variables[$name] = $value;
        }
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
        $this->assertNotSame('reverb', env('BROADCAST_CONNECTION'), 'The test environment must not outlive the boot.');
    }

    public function test_requests_to_reverb_time_out_after_two_seconds(): void
    {
        $pusher = Broadcast::connection('reverb')->getPusher();
        $client = (fn (): Client => $this->client)->call($pusher);

        $this->assertSame(2, $pusher->getSettings()['timeout']);
        $this->assertSame(2, $client->getConfig('connect_timeout'));
    }

    public function test_channel_auth_is_rate_limited(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route): bool => $route->uri() === 'api/v1/broadcasting/auth');

        $this->assertContains('throttle:chat-reads', $route->gatherMiddleware());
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

    public function test_a_guest_without_an_accept_header_cannot_authorize(): void
    {
        $this->post('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-members.1'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_a_banned_member_cannot_authorize(): void
    {
        $member = User::factory()->banned()->create();

        $this->authorize($member, "private-members.{$member->id}")->assertForbidden();
    }
}
