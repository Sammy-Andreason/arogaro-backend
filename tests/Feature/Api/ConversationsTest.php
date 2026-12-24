<?php

namespace Tests\Feature\Api;

use App\Models\Block;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ConversationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function listConversations(User $viewer, array $query = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($viewer))->getJson(route('conversations.index', $query));
    }

    public function test_requires_token(): void
    {
        $this->getJson(route('conversations.index'))->assertUnauthorized();
    }

    public function test_unfinished_member_gets_409(): void
    {
        $member = User::factory()->unfinished()->create();

        $this->listConversations($member)->assertConflict()->assertJsonPath('message', 'Finish your profile first.');
    }

    public function test_lists_conversations_newest_message_first_with_unread_counts(): void
    {
        $viewer = User::factory()->create();
        $older = $this->matchWithNewMember($viewer);
        $newer = $this->matchWithNewMember($viewer);
        $olderMember = $older->otherUser($viewer);
        $newerMember = $newer->otherUser($viewer);

        Message::factory()->between($newer, $newerMember)->create();
        Message::factory()->between($older, $olderMember)->create();
        Message::factory()->between($older, $olderMember)->create();
        Message::factory()->between($older, $olderMember)->read()->create();
        Message::factory()->between($older, $viewer)->create();
        $latest = Message::factory()->between($newer, $newerMember)->create();

        $response = $this->listConversations($viewer)->assertOk();

        $this->assertSame([$newer->id, $older->id], $response->json('data.*.match_id'));
        $this->assertSame([$newerMember->id, $olderMember->id], $response->json('data.*.member.id'));
        $this->assertSame([2, 2], $response->json('data.*.unread_count'));
        $this->assertSame($latest->id, $response->json('data.0.last_message.id'));
        $this->assertSame($newer->created_at->toIso8601String(), $response->json('data.0.matched_at'));
        $this->assertSame($viewer->id, $response->json('data.1.last_message.sender_id'));
        $this->assertSame(1, $response->json('meta.current_page'));
        $this->assertCount(1, $response->json('data.0.member.photos'));

        $countQueries = fn (): int => $this->queriesDuring(fn () => $this->listConversations($viewer)->assertOk());

        $withTwo = $countQueries();
        foreach (range(1, 3) as $ignored) {
            $match = $this->matchWithNewMember($viewer);
            Message::factory()->between($match, $match->otherUser($viewer))->create();
        }
        $withFive = $countQueries();

        $this->assertSame($withTwo, $withFive);
    }

    public function test_last_message_is_the_highest_id_even_with_equal_timestamps(): void
    {
        $viewer = User::factory()->create();
        $match = $this->matchWithNewMember($viewer);
        $member = $match->otherUser($viewer);
        Message::factory()->between($match, $member)->create();
        $last = Message::factory()->between($match, $viewer)->create();

        $this->listConversations($viewer)->assertOk()->assertJsonPath('data.0.last_message.id', $last->id);
    }

    public function test_a_match_without_messages_is_not_a_conversation(): void
    {
        $viewer = User::factory()->create();
        $this->matchWithNewMember($viewer);
        $chatting = $this->matchWithNewMember($viewer);
        Message::factory()->between($chatting, $viewer)->create();

        $this->listConversations($viewer)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.match_id', $chatting->id)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_a_conversation_hidden_by_a_block_is_not_listed(): void
    {
        $viewer = User::factory()->create();
        $blocked = $this->matchWithNewMember($viewer);
        $banned = $this->matchWithNewMember($viewer, User::factory()->banned()->create());
        Message::factory()->between($blocked, $viewer)->create();
        Message::factory()->between($banned, $viewer)->create();
        Block::factory()->create(['blocker_id' => $blocked->otherUser($viewer)->id, 'blocked_id' => $viewer->id]);

        $this->listConversations($viewer)->assertOk()->assertJsonCount(0, 'data');
        $this->listConversations($blocked->otherUser($viewer))->assertOk()->assertJsonCount(0, 'data');
    }
}
