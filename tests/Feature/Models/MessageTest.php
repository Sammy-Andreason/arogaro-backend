<?php

namespace Tests\Feature\Models;

use App\Enums\AccountStatus;
use App\Enums\MessageType;
use App\Exceptions\ConversationUnavailable;
use App\Models\Block;
use App\Models\Message;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_sends_a_text_message_to_their_match(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $match = UserMatch::between($sender, $recipient);

        $message = $sender->sendMessage($match, MessageType::Text, 'Kuzuzangpo la');

        $this->assertTrue($message->wasRecentlyCreated);
        $message->refresh();
        $this->assertSame($match->id, $message->match_id);
        $this->assertSame($sender->id, $message->sender_id);
        $this->assertSame(MessageType::Text, $message->type);
        $this->assertSame('Kuzuzangpo la', $message->body);
        $this->assertNull($message->read_at);
        $this->assertNull($message->client_id);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function blockDirections(): array
    {
        return collect(['sender blocked the recipient', 'recipient blocked the sender'])
            ->mapWithKeys(fn (string $name): array => [$name => [$name]])->all();
    }

    #[DataProvider('blockDirections')]
    public function test_sending_to_a_match_hidden_by_a_block_fails(string $case): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $match = UserMatch::between($sender, $recipient);
        match ($case) {
            'sender blocked the recipient' => Block::factory()->create(['blocker_id' => $sender->id, 'blocked_id' => $recipient->id]),
            'recipient blocked the sender' => Block::factory()->create(['blocker_id' => $recipient->id, 'blocked_id' => $sender->id]),
        };

        $this->assertConversationUnavailable(fn () => $sender->sendMessage($match, MessageType::Text, 'Hello'));

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_sending_to_someone_elses_match_fails(): void
    {
        [$outsider, $one, $two] = User::factory()->count(3)->create()->all();
        $match = UserMatch::between($one, $two);

        $this->assertConversationUnavailable(fn () => $outsider->sendMessage($match, MessageType::Text, 'Hello'));

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_sending_when_the_other_member_is_banned_fails(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $match = UserMatch::between($sender, $recipient);
        $recipient->forceFill(['status' => AccountStatus::Banned])->save();

        $this->assertConversationUnavailable(fn () => $sender->sendMessage($match, MessageType::Text, 'Hello'));

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_a_repeated_client_id_returns_the_first_message(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $match = UserMatch::between($sender, $recipient);
        $clientId = fake()->uuid();

        $first = $sender->sendMessage($match, MessageType::Text, 'First try', clientId: $clientId);
        $repeat = $sender->sendMessage($match, MessageType::Text, 'Retry', clientId: $clientId);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($repeat->wasRecentlyCreated);
        $this->assertSame($first->id, $repeat->id);
        $this->assertSame('First try', $repeat->body);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_the_same_client_id_from_two_senders_makes_two_messages(): void
    {
        [$one, $two] = User::factory()->count(2)->create()->all();
        $match = UserMatch::between($one, $two);
        $clientId = fake()->uuid();

        $fromOne = $one->sendMessage($match, MessageType::Text, 'Hi', clientId: $clientId);
        $fromTwo = $two->sendMessage($match, MessageType::Text, 'Hi back', clientId: $clientId);

        $this->assertTrue($fromTwo->wasRecentlyCreated);
        $this->assertNotSame($fromOne->id, $fromTwo->id);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_marking_read_touches_only_the_other_members_messages_up_to_the_id(): void
    {
        $this->freezeSecond();
        [$reader, $other, $stranger] = User::factory()->count(3)->create()->all();
        $match = UserMatch::between($reader, $other);
        $firstFromOther = Message::factory()->for($match, 'match')->create(['sender_id' => $other->id]);
        $ownMessage = Message::factory()->for($match, 'match')->create(['sender_id' => $reader->id]);
        $elsewhere = Message::factory()->for(UserMatch::between($reader, $stranger), 'match')->create(['sender_id' => $stranger->id]);
        $upTo = Message::factory()->for($match, 'match')->create(['sender_id' => $other->id]);
        $afterUpTo = Message::factory()->for($match, 'match')->create(['sender_id' => $other->id]);

        $changed = $match->markReadBy($reader, $upTo->id);

        $this->assertSame(2, $changed);
        $this->assertSame(now()->toDateTimeString(), $firstFromOther->fresh()->read_at?->toDateTimeString());
        $this->assertSame(now()->toDateTimeString(), $upTo->fresh()->read_at?->toDateTimeString());
        $this->assertNull($ownMessage->fresh()->read_at);
        $this->assertNull($elsewhere->fresh()->read_at);
        $this->assertNull($afterUpTo->fresh()->read_at);
    }

    /**
     * @param  callable(): mixed  $send
     */
    private function assertConversationUnavailable(callable $send): void
    {
        try {
            $send();
            $this->fail('Expected the conversation to be unavailable.');
        } catch (ConversationUnavailable $exception) {
            $this->assertSame("This conversation isn't available.", $exception->getMessage());
        }
    }
}
