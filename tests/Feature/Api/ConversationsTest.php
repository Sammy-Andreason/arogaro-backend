<?php

namespace Tests\Feature\Api;

use App\Models\Block;
use App\Models\Interest;
use App\Models\Message;
use App\Models\Photo;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    /**
     * Match the viewer with a new member who has one approved photo and one interest.
     */
    private function matchWithNewMember(User $viewer, ?User $member = null): UserMatch
    {
        $member ??= User::factory()->create();
        Photo::factory()->approved()->for($member)->create();
        $member->interests()->attach(Interest::factory()->create());

        return UserMatch::factory()->create(['user_one_id' => $viewer->id, 'user_two_id' => $member->id]);
    }

    private function message(UserMatch $match, User $sender): Message
    {
        return Message::factory()->for($match, 'match')->create(['sender_id' => $sender->id]);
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

        $this->message($newer, $newerMember);
        $this->message($older, $olderMember);
        $this->message($older, $olderMember);
        Message::factory()->for($older, 'match')->read()->create(['sender_id' => $olderMember->id]);
        $this->message($older, $viewer);
        $latest = $this->message($newer, $newerMember);

        $response = $this->listConversations($viewer)->assertOk();

        $this->assertSame([$newer->id, $older->id], $response->json('data.*.match_id'));
        $this->assertSame([$newerMember->id, $olderMember->id], $response->json('data.*.member.id'));
        $this->assertSame([2, 2], $response->json('data.*.unread_count'));
        $this->assertSame($latest->id, $response->json('data.0.last_message.id'));
        $this->assertSame($newer->created_at->toIso8601String(), $response->json('data.0.matched_at'));
        $this->assertSame($viewer->id, $response->json('data.1.last_message.sender_id'));
        $this->assertSame(1, $response->json('meta.current_page'));
        $this->assertCount(1, $response->json('data.0.member.photos'));

        $countQueries = function () use ($viewer): int {
            $queries = 0;
            DB::listen(function () use (&$queries): void {
                $queries++;
            });
            $this->listConversations($viewer)->assertOk();

            return $queries;
        };

        $withTwo = $countQueries();
        foreach (range(1, 3) as $ignored) {
            $match = $this->matchWithNewMember($viewer);
            $this->message($match, $match->otherUser($viewer));
        }
        $withFive = $countQueries();

        $this->assertSame($withTwo, $withFive);
    }

    public function test_last_message_is_the_highest_id_even_with_equal_timestamps(): void
    {
        $viewer = User::factory()->create();
        $match = $this->matchWithNewMember($viewer);
        $member = $match->otherUser($viewer);
        $this->message($match, $member);
        $last = $this->message($match, $viewer);

        $this->assertSame($last->id, $match->latestMessage()->value('id'));
        $this->listConversations($viewer)->assertOk()->assertJsonPath('data.0.last_message.id', $last->id);
    }

    public function test_a_match_without_messages_is_not_a_conversation(): void
    {
        $viewer = User::factory()->create();
        $this->matchWithNewMember($viewer);
        $chatting = $this->matchWithNewMember($viewer);
        $this->message($chatting, $viewer);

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
        $this->message($blocked, $viewer);
        $this->message($banned, $viewer);
        Block::factory()->create(['blocker_id' => $blocked->otherUser($viewer)->id, 'blocked_id' => $viewer->id]);

        $this->listConversations($viewer)->assertOk()->assertJsonCount(0, 'data');
        $this->listConversations($blocked->otherUser($viewer))->assertOk()->assertJsonCount(0, 'data');
    }
}
