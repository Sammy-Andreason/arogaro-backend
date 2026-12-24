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
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private User $recipient;

    private UserMatch $match;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        [$this->sender, $this->recipient] = User::factory()->count(2)->create()->all();
        $this->match = UserMatch::between($this->sender, $this->recipient);
    }

    public function test_a_member_sends_a_text_message_to_their_match(): void
    {
        $message = $this->sender->sendMessage($this->match, MessageType::Text, 'Kuzuzangpo la');

        $this->assertTrue($message->wasRecentlyCreated);
        $message->refresh();
        $this->assertSame($this->match->id, $message->match_id);
        $this->assertSame($this->sender->id, $message->sender_id);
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
        [$blocker, $blocked] = $senderBlocks ? [$this->sender, $this->recipient] : [$this->recipient, $this->sender];
        Block::factory()->create(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id]);

        $this->assertThrows(fn () => $this->sender->sendMessage($this->match, MessageType::Text, 'Hello'), ConversationUnavailable::class);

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
        $clientId = fake()->uuid();

        $first = $this->sender->sendMessage($this->match, MessageType::Text, 'First try', clientId: $clientId);
        $repeat = $this->sender->sendMessage($this->match, MessageType::Text, 'Retry', clientId: $clientId);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($repeat->wasRecentlyCreated);
        $this->assertSame($first->id, $repeat->id);
        $this->assertSame('First try', $repeat->body);
        $this->assertDatabaseCount('messages', 1);

        $upperCaseRepeat = $this->sender->sendMessage($this->match, MessageType::Text, 'Retry', clientId: strtoupper($clientId));

        $this->assertSame($first->id, $upperCaseRepeat->id);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_a_client_id_used_in_another_match_is_rejected(): void
    {
        $clientId = fake()->uuid();
        $this->sender->sendMessage(UserMatch::between($this->sender, User::factory()->create()), MessageType::Text, 'Hi', clientId: $clientId);

        $this->assertThrows(
            fn () => $this->sender->sendMessage($this->match, MessageType::Text, 'Hi', clientId: $clientId),
            ValidationException::class,
            'This message was already sent in another conversation.',
        );

        $this->assertSame(0, $this->match->messages()->count());
    }

    public function test_the_same_client_id_from_two_senders_makes_two_messages(): void
    {
        $clientId = fake()->uuid();

        $fromOne = $this->sender->sendMessage($this->match, MessageType::Text, 'Hi', clientId: $clientId);
        $fromTwo = $this->recipient->sendMessage($this->match, MessageType::Text, 'Hi back', clientId: $clientId);

        $this->assertTrue($fromTwo->wasRecentlyCreated);
        $this->assertNotSame($fromOne->id, $fromTwo->id);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_marking_read_touches_only_the_other_members_messages_up_to_the_id(): void
    {
        $this->freezeSecond();
        [$reader, $other, $stranger] = User::factory()->count(3)->create()->all();
        $match = UserMatch::between($reader, $other);
        $firstFromOther = Message::factory()->between($match, $other)->create();
        $ownMessage = Message::factory()->between($match, $reader)->create();
        $elsewhere = Message::factory()->between(UserMatch::between($reader, $stranger), $stranger)->create();
        $upTo = Message::factory()->between($match, $other)->create();
        $afterUpTo = Message::factory()->between($match, $other)->create();

        $changed = $match->markReadBy($reader, $upTo->id, now());

        $this->assertSame(2, $changed);
        $this->assertSame(now()->toDateTimeString(), $firstFromOther->fresh()->read_at?->toDateTimeString());
        $this->assertSame(now()->toDateTimeString(), $upTo->fresh()->read_at?->toDateTimeString());
        $this->assertNull($ownMessage->fresh()->read_at);
        $this->assertNull($elsewhere->fresh()->read_at);
        $this->assertNull($afterUpTo->fresh()->read_at);
    }

    /**
     * @return array<string, array{MessageType, ?string, bool, ?int}>
     */
    public static function brokenMessages(): array
    {
        return [
            'text without a body' => [MessageType::Text, null, false, null],
            'text with a blank body' => [MessageType::Text, '  ', false, null],
            'image without a file' => [MessageType::Image, null, false, null],
            'voice without a file' => [MessageType::Voice, null, false, 2],
            'voice without a duration' => [MessageType::Voice, null, true, null],
            'voice of no length' => [MessageType::Voice, null, true, 0],
            'voice over the longest duration' => [MessageType::Voice, null, true, 121],
        ];
    }

    #[DataProvider('brokenMessages')]
    public function test_a_message_missing_its_content_is_refused(MessageType $type, ?string $body, bool $withFile, ?int $duration): void
    {
        $file = $withFile ? UploadedFile::fake()->create('note.m4a') : null;

        $this->assertThrows(
            fn () => $this->sender->sendMessage($this->match, $type, $body, $file, $duration),
            InvalidArgumentException::class,
        );

        $this->assertDatabaseCount('messages', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_text_keeps_a_body_and_only_voice_keeps_a_duration(): void
    {
        $image = $this->sender->sendMessage($this->match, MessageType::Image, 'Caption', UploadedFile::fake()->image('a.jpg', 16, 16), 5);
        $text = $this->sender->sendMessage($this->match, MessageType::Text, 'Hi', duration: 5);

        $this->assertNull($image->body);
        $this->assertNull($image->duration);
        $this->assertNull($text->duration);
        $this->assertNull($text->media_path);
    }
}
