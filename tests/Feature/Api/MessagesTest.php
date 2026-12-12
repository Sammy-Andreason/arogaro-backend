<?php

namespace Tests\Feature\Api;

use App\Models\Block;
use App\Models\Message;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
    private function listMessages(User $viewer, array $query = [], ?UserMatch $match = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($viewer))
            ->getJson(route('matches.messages.index', ['match' => $match ?? $this->match, ...$query]));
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

    /**
     * @return array<int, Message>
     */
    private function messagesFrom(User $sender, int $count): array
    {
        return Message::factory()->count($count)->for($this->match, 'match')->create(['sender_id' => $sender->id])->all();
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

        $this->send($this->sender, ['type' => 'text', 'body' => 'Still there?'])
            ->assertNotFound()
            ->assertExactJson(['message' => "This conversation isn't available."]);

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_the_404_body_is_the_conversation_message(): void
    {
        $outsider = User::factory()->create();
        $foreign = UserMatch::between(User::factory()->create(), User::factory()->create());
        Block::factory()->create(['blocker_id' => $this->sender->id, 'blocked_id' => $this->recipient->id]);

        foreach ([[$this->recipient, $this->match], [$outsider, $foreign]] as [$viewer, $match]) {
            $this->listMessages($viewer, [], $match)
                ->assertNotFound()
                ->assertExactJson(['message' => "This conversation isn't available."]);
        }

        $this->listMessages($this->sender, [], UserMatch::make()->forceFill(['id' => 999999]))
            ->assertNotFound()
            ->assertExactJson(['message' => "This conversation isn't available."]);
    }

    public function test_another_members_match_is_404(): void
    {
        $outsider = User::factory()->create();
        $message = $this->messagesFrom($this->sender, 1)[0];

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
        $messages = collect([...$this->messagesFrom($this->sender, 20), ...$this->messagesFrom($this->recipient, 15)]);
        $newestFirst = $messages->pluck('id')->sortDesc()->values();

        $first = $this->listMessages($this->recipient)->assertOk()->assertJsonPath('meta.has_more', true);
        $this->assertSame($newestFirst->take(30)->all(), $first->json('data.*.id'));

        $second = $this->listMessages($this->recipient, ['before' => $first->json('data.29.id')])
            ->assertOk()->assertJsonPath('meta.has_more', false);
        $this->assertSame($newestFirst->slice(30)->values()->all(), $second->json('data.*.id'));
    }

    public function test_after_returns_newer_messages_oldest_first_and_pages_without_a_hole(): void
    {
        $cursor = $this->messagesFrom($this->sender, 1)[0];
        $newer = collect($this->messagesFrom($this->recipient, 40))->pluck('id')->all();

        $first = $this->listMessages($this->sender, ['after' => $cursor->id])->assertOk()->assertJsonPath('meta.has_more', true);
        $second = $this->listMessages($this->sender, ['after' => $first->json('data.29.id')])
            ->assertOk()->assertJsonPath('meta.has_more', false);

        $this->assertSame($newer, [...$first->json('data.*.id'), ...$second->json('data.*.id')]);
    }

    public function test_per_page_is_bounded(): void
    {
        $this->messagesFrom($this->sender, 3);

        $this->listMessages($this->sender, ['per_page' => 2])->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', true);
        $this->listMessages($this->sender, ['per_page' => config('chat.max_per_page') + 1])->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_before_and_after_together_are_rejected(): void
    {
        $message = $this->messagesFrom($this->sender, 1)[0];

        $this->listMessages($this->sender, ['before' => $message->id, 'after' => $message->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['before', 'after']);
    }

    public function test_marking_read_up_to_an_id_leaves_later_messages_unread(): void
    {
        [$first, $second, $third] = $this->messagesFrom($this->sender, 3);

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
        $received = $this->messagesFrom($this->sender, 2);
        $own = $this->messagesFrom($this->recipient, 1)[0];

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
        $token = $this->tokenFor($this->sender);
        $limit = config('chat.messages_per_minute');

        foreach (range(1, $limit) as $ignored) {
            $this->send($this->sender, ['type' => 'text', 'body' => 'Hi'], token: $token)->assertCreated();
        }

        $this->send($this->sender, ['type' => 'text', 'body' => 'Hi'], token: $token)->assertTooManyRequests();
        $this->assertDatabaseCount('messages', $limit);
    }

    public function test_chat_does_not_spend_the_general_api_budget(): void
    {
        $token = $this->tokenFor($this->sender);

        foreach (range(1, 70) as $ignored) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->getJson(route('matches.messages.index', $this->match))->assertOk();
        }

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('me.show'))->assertOk();
    }
}
