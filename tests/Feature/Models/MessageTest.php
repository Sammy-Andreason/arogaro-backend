<?php

namespace Tests\Feature\Models;

use App\Enums\MessageType;
use App\Exceptions\ConversationUnavailable;
use App\Models\Block;
use App\Models\Message;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
     * @return array<string, array{bool}>
     */
    public static function blockDirections(): array
    {
        return ['sender blocked the recipient' => [true], 'recipient blocked the sender' => [false]];
    }

    #[DataProvider('blockDirections')]
    public function test_sending_to_a_match_hidden_by_a_block_fails(bool $senderBlocks): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $match = UserMatch::between($sender, $recipient);
        [$blocker, $blocked] = $senderBlocks ? [$sender, $recipient] : [$recipient, $sender];
        Block::factory()->create(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id]);

        $this->assertThrows(fn () => $sender->sendMessage($match, MessageType::Text, 'Hello'), ConversationUnavailable::class);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_sending_to_someone_elses_match_fails(): void
    {
        [$outsider, $one, $two] = User::factory()->count(3)->create()->all();
        $match = UserMatch::between($one, $two);

        $this->assertThrows(fn () => $outsider->sendMessage($match, MessageType::Text, 'Hello'), ConversationUnavailable::class);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_sending_when_the_other_member_is_banned_fails(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->banned()->create();
        $match = UserMatch::between($sender, $recipient);

        $this->assertThrows(fn () => $sender->sendMessage($match, MessageType::Text, 'Hello'), ConversationUnavailable::class);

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

    public function test_a_client_id_used_in_another_match_is_rejected(): void
    {
        [$sender, $recipient, $other] = User::factory()->count(3)->create()->all();
        $match = UserMatch::between($sender, $recipient);
        $clientId = fake()->uuid();
        $sender->sendMessage(UserMatch::between($sender, $other), MessageType::Text, 'Hi', clientId: $clientId);

        $this->assertThrows(
            fn () => $sender->sendMessage($match, MessageType::Text, 'Hi', clientId: $clientId),
            ValidationException::class,
            'This message was already sent in another conversation.',
        );

        $this->assertSame(0, $match->messages()->count());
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
     * @return array<string, array{MessageType, ?string, bool, ?int, string}>
     */
    public static function brokenMessages(): array
    {
        return [
            'text without a body' => [MessageType::Text, null, false, null, 'body'],
            'image without a file' => [MessageType::Image, null, false, null, 'image'],
            'voice without a file' => [MessageType::Voice, null, false, 2, 'voice'],
            'voice without a duration' => [MessageType::Voice, null, true, null, 'duration'],
        ];
    }

    #[DataProvider('brokenMessages')]
    public function test_a_message_missing_its_content_is_refused(MessageType $type, ?string $body, bool $withFile, ?int $duration, string $field): void
    {
        Storage::fake('local');
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $match = UserMatch::between($sender, $recipient);
        $file = $withFile ? UploadedFile::fake()->createWithContent('note.m4a', file_get_contents(base_path('tests/Fixtures/voice-note.m4a'))) : null;

        try {
            $sender->sendMessage($match, $type, $body, $file, $duration);
            $this->fail('The message was sent.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }

        $this->assertDatabaseCount('messages', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_text_keeps_a_body_and_only_voice_keeps_a_duration(): void
    {
        Storage::fake('local');
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $match = UserMatch::between($sender, $recipient);

        $image = $sender->sendMessage($match, MessageType::Image, 'Caption', UploadedFile::fake()->image('a.jpg', 400, 400), 5);
        $text = $sender->sendMessage($match, MessageType::Text, 'Hi', duration: 5);

        $this->assertNull($image->body);
        $this->assertNull($image->duration);
        $this->assertNull($text->duration);
        $this->assertNull($text->media_path);
    }
}
