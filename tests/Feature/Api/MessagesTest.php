<?php

namespace Tests\Feature\Api;

use App\Enums\AccountStatus;
use App\Events\MessageSent;
use App\Events\MessagesRead;
use App\Models\Block;
use App\Models\Message;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private User $recipient;

    private UserMatch $match;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();

        [$this->sender, $this->recipient] = User::factory()->count(2)->create()->all();
        $this->match = UserMatch::between($this->sender, $this->recipient);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function listMessages(User $viewer, array $query = [], ?UserMatch $match = null, ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token ?? $this->tokenFor($viewer))
            ->getJson(route('matches.messages.index', ['conversation' => $match ?? $this->match, ...$query]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(User $sender, array $data, ?UserMatch $match = null, ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token ?? $this->tokenFor($sender))
            ->postJson(route('matches.messages.store', $match ?? $this->match), $data);
    }

    private function markRead(User $reader, mixed $upTo, ?UserMatch $match = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($reader))
            ->postJson(route('matches.read', $match ?? $this->match), ['up_to' => $upTo]);
    }

    public function test_requires_token(): void
    {
        $this->getJson(route('matches.messages.index', $this->match))->assertUnauthorized();
        $this->postJson(route('matches.messages.store', $this->match))->assertUnauthorized();
        $this->postJson(route('matches.read', $this->match))->assertUnauthorized();
    }

    public function test_sends_a_text_message(): void
    {
        $clientId = (string) Str::uuid();

        $response = $this->send($this->sender, ['type' => 'text', 'body' => 'Kuzuzangpo la', 'client_id' => $clientId])
            ->assertCreated();

        $message = Message::sole();
        $response->assertExactJson(['data' => [
            'id' => $message->id,
            'match_id' => $this->match->id,
            'sender_id' => $this->sender->id,
            'type' => 'text',
            'body' => 'Kuzuzangpo la',
            'media_url' => null,
            'duration' => null,
            'client_id' => $clientId,
            'sent_at' => now()->toIso8601String(),
            'read_at' => null,
        ]]);
    }

    public function test_a_full_length_dzongkha_message_is_accepted(): void
    {
        $body = str_repeat('ཀ', config('chat.message_max_length'));

        $this->send($this->sender, ['type' => 'text', 'body' => $body])->assertCreated()->assertJsonPath('data.body', $body);
    }

    public function test_a_repeated_client_id_returns_200_with_the_same_message(): void
    {
        $data = ['type' => 'text', 'body' => 'Hello', 'client_id' => (string) Str::uuid()];

        $first = $this->send($this->sender, $data)->assertCreated();
        $this->send($this->sender, $data)->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_a_client_id_is_lowercased_so_its_case_does_not_make_a_second_message(): void
    {
        $clientId = (string) Str::uuid();

        $first = $this->send($this->sender, ['type' => 'text', 'body' => 'Hello', 'client_id' => strtoupper($clientId)])
            ->assertCreated()
            ->assertJsonPath('data.client_id', $clientId);
        $this->send($this->sender, ['type' => 'text', 'body' => 'Hello', 'client_id' => $clientId])
            ->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_a_client_id_used_in_another_conversation_is_rejected(): void
    {
        $other = UserMatch::between($this->sender, User::factory()->create());
        $data = ['type' => 'text', 'body' => 'Hello', 'client_id' => (string) Str::uuid()];
        $this->send($this->sender, $data, $other)->assertCreated();

        $this->send($this->sender, $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_id' => 'This message was already sent in another conversation.']);

        $this->assertSame(0, $this->match->messages()->count());
    }

    public function test_blank_and_too_long_bodies_are_rejected(): void
    {
        $this->send($this->sender, ['type' => 'text'])
            ->assertUnprocessable()->assertJsonValidationErrors(['body' => 'Write a message first.']);
        $this->send($this->sender, ['type' => 'text', 'body' => "  \n\t "])
            ->assertUnprocessable()->assertJsonValidationErrors(['body' => 'Write a message first.']);
        $this->send($this->sender, ['type' => 'text', 'body' => str_repeat('a', config('chat.message_max_length') + 1)])
            ->assertUnprocessable()->assertJsonValidationErrors(['body' => 'Messages can be up to 2000 characters.']);
        $this->send($this->sender, ['type' => 'sticker', 'body' => 'Hi'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->send($this->sender, ['type' => 'text', 'body' => 'Hi', 'client_id' => 'not-a-uuid'])
            ->assertUnprocessable()->assertJsonValidationErrors('client_id');

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_sending_after_being_blocked_is_404_and_stores_nothing(): void
    {
        $this->send($this->sender, ['type' => 'text', 'body' => 'Hello'])->assertCreated();
        Block::factory()->create(['blocker_id' => $this->recipient->id, 'blocked_id' => $this->sender->id]);
        Event::fake(MessageSent::class);

        $this->send($this->sender, ['type' => 'text', 'body' => 'Still there?'])
            ->assertNotFound()
            ->assertExactJson(['message' => "This conversation isn't available."]);

        $this->assertDatabaseCount('messages', 1);
        Event::assertNotDispatched(MessageSent::class);
    }

    /**
     * @return array<string, array{AccountStatus}>
     */
    public static function lockedOutStatuses(): array
    {
        return ['banned' => [AccountStatus::Banned], 'suspended' => [AccountStatus::Suspended]];
    }

    #[DataProvider('lockedOutStatuses')]
    public function test_the_conversation_and_its_media_are_404_once_the_other_member_is_locked_out(AccountStatus $status): void
    {
        Storage::fake('local');
        $image = Message::factory()->between($this->match, $this->sender)->image()->create();
        Message::mediaDisk()->put($image->media_path, 'jpeg-bytes');
        $mediaPath = route('matches.messages.media', [$this->match, $image], absolute: false);

        $this->listMessages($this->recipient)->assertOk();
        $this->withToken($this->tokenFor($this->recipient))->getJson($mediaPath)->assertOk();

        $this->sender->changeStatus($status);

        $this->listMessages($this->recipient)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenFor($this->recipient))->getJson($mediaPath)->assertNotFound();
    }

    public function test_the_404_body_is_the_conversation_message(): void
    {
        $outsider = User::factory()->create();
        $foreign = UserMatch::between(User::factory()->create(), User::factory()->create());
        Block::factory()->create(['blocker_id' => $this->sender->id, 'blocked_id' => $this->recipient->id]);

        $unknown = UserMatch::make()->forceFill(['id' => 999999]);

        foreach ([[$this->recipient, $this->match], [$outsider, $foreign], [$this->sender, $unknown]] as [$viewer, $match]) {
            $this->listMessages($viewer, [], $match)
                ->assertNotFound()
                ->assertExactJson(['message' => "This conversation isn't available."]);
        }
    }

    public function test_another_members_match_is_404(): void
    {
        $outsider = User::factory()->create();
        $message = Message::factory()->between($this->match, $this->sender)->create();

        $this->listMessages($outsider)->assertNotFound();
        $this->send($outsider, ['type' => 'text', 'body' => 'Hi'])->assertNotFound();
        $this->markRead($outsider, $message->id)->assertNotFound();

        $this->assertDatabaseCount('messages', 1);
        $this->assertNull($message->fresh()->read_at);
    }

    public function test_a_locked_out_or_unfinished_member_is_refused_before_the_conversation_is_looked_up(): void
    {
        $banned = User::factory()->banned()->create();
        $bannedMatch = UserMatch::between($banned, $this->recipient);

        $this->listMessages($banned, [], $bannedMatch)->assertForbidden()->assertJsonPath('status', 'banned');
        $this->listMessages(User::factory()->unfinished()->create())->assertConflict();
    }

    public function test_lists_messages_newest_first_and_pages_with_before(): void
    {
        Message::factory()->count(3)->between($this->match, $this->sender)->create();
        Message::factory()->count(2)->between($this->match, $this->recipient)->create();
        $newestFirst = Message::orderByDesc('id')->pluck('id');

        $first = $this->listMessages($this->recipient, ['per_page' => 2])->assertOk()->assertJsonPath('meta.has_more', true);
        $second = $this->listMessages($this->recipient, ['per_page' => 2, 'before' => $first->json('data.1.id')])
            ->assertOk()->assertJsonPath('meta.has_more', true);
        $third = $this->listMessages($this->recipient, ['per_page' => 2, 'before' => $second->json('data.1.id')])
            ->assertOk()->assertJsonPath('meta.has_more', false);

        $this->assertSame($newestFirst->all(), [...$first->json('data.*.id'), ...$second->json('data.*.id'), ...$third->json('data.*.id')]);
    }

    public function test_after_returns_newer_messages_oldest_first_and_pages_without_a_hole(): void
    {
        $cursor = Message::factory()->between($this->match, $this->sender)->create();
        $newer = Message::factory()->count(4)->between($this->match, $this->recipient)->create()->pluck('id')->all();

        $first = $this->listMessages($this->sender, ['per_page' => 2, 'after' => $cursor->id])
            ->assertOk()->assertJsonPath('meta.has_more', true);
        $second = $this->listMessages($this->sender, ['per_page' => 2, 'after' => $first->json('data.1.id')])
            ->assertOk()->assertJsonPath('meta.has_more', false);

        $this->assertSame($newer, [...$first->json('data.*.id'), ...$second->json('data.*.id')]);
    }

    public function test_the_default_page_holds_the_configured_number_of_messages(): void
    {
        Message::factory()->count(config('chat.per_page') + 1)->between($this->match, $this->sender)->create();

        $this->listMessages($this->sender)->assertOk()
            ->assertJsonCount(config('chat.per_page'), 'data')
            ->assertJsonPath('meta.has_more', true);
    }

    public function test_per_page_is_bounded(): void
    {
        Message::factory()->count(3)->between($this->match, $this->sender)->create();

        $this->listMessages($this->sender, ['per_page' => 2])->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', true);
        $this->listMessages($this->sender, ['per_page' => config('chat.max_per_page') + 1])->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_before_and_after_together_are_rejected(): void
    {
        $message = Message::factory()->between($this->match, $this->sender)->create();

        $this->listMessages($this->sender, ['before' => $message->id, 'after' => $message->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['before', 'after']);
    }

    public function test_marking_read_up_to_an_id_leaves_later_messages_unread(): void
    {
        [$first, $second, $third] = Message::factory()->count(3)->between($this->match, $this->sender)->create();

        $this->markRead($this->recipient, $second->id)->assertOk()->assertExactJson(['data' => [
            'match_id' => $this->match->id,
            'up_to' => $second->id,
            'read_at' => now()->toIso8601String(),
            'unread_count' => 1,
        ]]);

        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNotNull($second->fresh()->read_at);
        $this->assertNull($third->fresh()->read_at);
    }

    public function test_marking_read_zeroes_the_unread_count_and_sets_read_at(): void
    {
        $received = Message::factory()->count(2)->between($this->match, $this->sender)->create();
        $own = Message::factory()->between($this->match, $this->recipient)->create();

        $this->markRead($this->recipient, $own->id)->assertOk()->assertJsonPath('data.unread_count', 0);

        foreach ($received as $message) {
            $this->assertSame(now()->toIso8601String(), $message->fresh()->read_at->toIso8601String());
        }
        $this->assertNull($own->fresh()->read_at);
        $this->listMessages($this->sender)->assertOk()->assertJsonPath('data.1.read_at', now()->toIso8601String());
    }

    public function test_up_to_must_be_a_message_in_this_conversation(): void
    {
        $elsewhere = Message::factory()->create();

        $this->markRead($this->recipient, $elsewhere->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['up_to' => "This message isn't in this conversation."]);
        $this->markRead($this->recipient, null)->assertUnprocessable()->assertJsonValidationErrors('up_to');
    }

    public function test_sending_is_limited_per_minute(): void
    {
        config(['chat.messages_per_minute' => 2]);
        $token = $this->tokenFor($this->sender);

        $this->send($this->sender, ['type' => 'text', 'body' => 'Hi'], token: $token)->assertCreated();
        $this->send($this->sender, ['type' => 'text', 'body' => 'Hi'], token: $token)->assertCreated();
        $this->send($this->sender, ['type' => 'text', 'body' => 'Hi'], token: $token)->assertTooManyRequests();

        $this->assertDatabaseCount('messages', 2);
    }

    public function test_reading_is_limited_per_minute(): void
    {
        config(['chat.chat_reads_per_minute' => 2]);
        $token = $this->tokenFor($this->sender);

        $this->listMessages($this->sender, token: $token)->assertOk();
        $this->listMessages($this->sender, token: $token)->assertOk();
        $this->listMessages($this->sender, token: $token)->assertTooManyRequests();
    }

    public function test_chat_does_not_spend_the_general_api_budget(): void
    {
        $limiters = [
            'conversations.index' => 'throttle:chat-reads',
            'matches.messages.index' => 'throttle:chat-reads',
            'matches.messages.store' => 'throttle:messages',
            'matches.read' => 'throttle:chat-reads',
            'matches.messages.media' => 'throttle:chat-reads',
        ];

        foreach ($limiters as $name => $limiter) {
            $route = Route::getRoutes()->getByName($name);
            $middleware = array_diff($route->gatherMiddleware(), $route->excludedMiddleware());

            $this->assertNotContains('throttle:60,1', $middleware, $name);
            $this->assertContains($limiter, $middleware, $name);
        }
    }

    public function test_sending_broadcasts_to_the_recipient_only(): void
    {
        Event::fake(MessageSent::class);

        $id = $this->send($this->sender, ['type' => 'text', 'body' => 'Kuzuzangpo la'])->assertCreated()->json('data.id');

        Event::assertDispatchedTimes(MessageSent::class, 1);
        Event::assertDispatched(MessageSent::class, function (MessageSent $event) use ($id): bool {
            return $event->broadcastOn() == [new PrivateChannel("members.{$this->recipient->id}")]
                && $event->broadcastAs() === 'message.sent'
                && $event->broadcastWith() === ['id' => $id, 'match_id' => $this->match->id, 'sender_id' => $this->sender->id];
        });
    }

    public function test_a_2000_character_dzongkha_message_is_stored_whole_and_broadcast_thin(): void
    {
        Event::fake(MessageSent::class);
        $body = str_repeat('ཀ', config('chat.message_max_length'));

        $this->send($this->sender, ['type' => 'text', 'body' => $body])->assertCreated()->assertJsonPath('data.body', $body);

        $this->assertSame($body, Message::sole()->body);
        Event::assertDispatched(MessageSent::class, function (MessageSent $event): bool {
            $frame = json_encode(['event' => $event->broadcastAs(), 'data' => $event->broadcastWith()]);

            return strlen($frame) < 1024;
        });
    }

    public function test_a_client_id_repeat_does_not_broadcast_again(): void
    {
        Event::fake(MessageSent::class);
        $data = ['type' => 'text', 'body' => 'Hello', 'client_id' => (string) Str::uuid()];

        $this->send($this->sender, $data)->assertCreated();
        $this->send($this->sender, $data)->assertOk();

        Event::assertDispatchedTimes(MessageSent::class, 1);
    }

    public function test_marking_read_tells_the_sender_once(): void
    {
        Event::fake(MessagesRead::class);
        [, $second] = Message::factory()->count(2)->between($this->match, $this->sender)->create();

        $readAt = $this->markRead($this->recipient, $second->id)->assertOk()->json('data.read_at');
        $this->markRead($this->recipient, $second->id)->assertOk();

        Event::assertDispatchedTimes(MessagesRead::class, 1);
        Event::assertDispatched(MessagesRead::class, function (MessagesRead $event) use ($second, $readAt): bool {
            return $event->broadcastOn() == [new PrivateChannel("members.{$this->sender->id}")]
                && $event->broadcastAs() === 'messages.read'
                && $event->broadcastWith() === [
                    'match_id' => $this->match->id,
                    'reader_id' => $this->recipient->id,
                    'up_to' => $second->id,
                    'read_at' => $readAt,
                ];
        });
    }

    public function test_a_failing_broadcaster_does_not_fail_the_send(): void
    {
        Exceptions::fake();
        Broadcast::extend('failing', fn (): Broadcaster => Mockery::mock(Broadcaster::class)
            ->shouldReceive('broadcast')->andThrow(new BroadcastException('The WebSocket server is down.'))->getMock());
        config(['broadcasting.connections.failing' => ['driver' => 'failing'], 'broadcasting.default' => 'failing']);

        $this->send($this->sender, ['type' => 'text', 'body' => 'Hello'])->assertCreated();
        $id = Message::factory()->between($this->match, $this->sender)->create()->id;
        $this->markRead($this->recipient, $id)->assertOk();

        $this->assertDatabaseCount('messages', 2);
        Exceptions::assertReportedCount(2);
        Exceptions::assertReported(BroadcastException::class);
    }
}
