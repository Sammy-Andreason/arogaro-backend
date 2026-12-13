<?php

namespace Tests\Feature\Api;

use App\Models\Block;
use App\Models\Message;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class MessageMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private User $recipient;

    private UserMatch $match;

    /**
     * Open temporary files backing real uploads, closed (and so deleted) with the test.
     *
     * @var array<int, resource>
     */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        [$this->sender, $this->recipient] = User::factory()->count(2)->create()->all();
        $this->match = UserMatch::between($this->sender, $this->recipient);
    }

    protected function tearDown(): void
    {
        array_map(fclose(...), $this->temporaryFiles);
        $this->temporaryFiles = [];

        parent::tearDown();
    }

    /**
     * Post a multipart message as the member.
     *
     * @param  array<string, mixed>  $data
     */
    private function send(User $sender, array $data, ?UserMatch $match = null, ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token ?? $this->tokenFor($sender))
            ->withHeader('Accept', 'application/json')
            ->post(route('matches.messages.store', $match ?? $this->match), $data);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function fetchMedia(User $viewer, Message|int $message, ?UserMatch $match = null, array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($viewer))
            ->withHeaders(['Accept' => 'application/json', ...$headers])
            ->get(route('matches.messages.media', [$match ?? $this->match, $message]));
    }

    private function image(int $width = 16, int $height = 16): UploadedFile
    {
        return UploadedFile::fake()->image('photo.jpg', $width, $height);
    }

    private function voiceNote(string $fixture = 'voice-note.m4a'): UploadedFile
    {
        return $this->upload('note.m4a', file_get_contents($this->fixture($fixture)));
    }

    /**
     * A real upload of the contents, whose MIME type is detected from the bytes as for a request from the app. (A fake
     * file reports the type of its name's extension.)
     */
    private function upload(string $name, string $contents): UploadedFile
    {
        $handle = tmpfile();
        fwrite($handle, $contents);
        $this->temporaryFiles[] = $handle;

        return new UploadedFile(stream_get_meta_data($handle)['uri'], $name, null, null, true);
    }

    /**
     * A 16×16 JPEG whose Exif carries a GPS IFD with a latitude reference.
     */
    private function jpegWithGps(): string
    {
        return $this->jpegWithExif(
            pack('v', 0x8825).pack('v', 4).pack('V', 1).pack('V', 26),
            pack('v', 1).pack('v', 0x0001).pack('v', 2).pack('V', 2)."N\0\0\0".pack('V', 0),
        );
    }

    /**
     * Send an image as the sender and return the stored message.
     */
    private function sendImage(?UserMatch $match = null): Message
    {
        return Message::find($this->send($this->sender, ['type' => 'image', 'image' => $this->image()], $match)->assertCreated()->json('data.id'));
    }

    /**
     * @return array<int, string>
     */
    private function storedFiles(): array
    {
        return Storage::disk('local')->allFiles();
    }

    private function assertNothingStored(): void
    {
        $this->assertDatabaseCount('messages', 0);
        $this->assertSame([], $this->storedFiles());
    }

    public function test_sends_an_image_message(): void
    {
        config(['chat.image_stored_max_side' => 15]);

        $response = $this->send($this->sender, ['type' => 'image', 'image' => $this->image(30, 20)])->assertCreated();

        $message = Message::sole();
        $response->assertJsonPath('data.type', 'image')
            ->assertJsonPath('data.body', null)
            ->assertJsonPath('data.duration', null)
            ->assertJsonPath('data.media_url', route('matches.messages.media', [$this->match, $message]));

        $this->assertMatchesRegularExpression("#^chat/{$this->match->id}/[0-9a-f-]{36}\.jpg$#", $message->media_path);
        $this->assertSame([$message->media_path], $this->storedFiles());
        [$width, $height, $type] = getimagesizefromstring(Storage::disk('local')->get($message->media_path));
        $this->assertSame(IMAGETYPE_JPEG, $type);
        $this->assertSame([15, 10], [$width, $height]);
    }

    public function test_the_media_url_is_built_on_the_app_url_whatever_host_the_request_arrived_on(): void
    {
        config(['app.url' => 'https://api.example.test']);

        $response = $this->withToken($this->tokenFor($this->sender))
            ->withHeader('Accept', 'application/json')
            ->post('http://10.0.0.5'.route('matches.messages.store', $this->match, absolute: false), ['type' => 'image', 'image' => $this->image()])
            ->assertCreated();

        $this->assertSame(
            'https://api.example.test'.route('matches.messages.media', [$this->match, Message::sole()], absolute: false),
            $response->json('data.media_url'),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function voiceFixtures(): array
    {
        return ['m4a container' => ['voice-note.m4a'], 'mp4-branded container' => ['voice-note-mp4.m4a']];
    }

    #[DataProvider('voiceFixtures')]
    public function test_sends_a_voice_message_with_each_fixture(string $fixture): void
    {
        $this->send($this->sender, ['type' => 'voice', 'voice' => $this->voiceNote($fixture), 'duration' => 2])
            ->assertCreated()
            ->assertJsonPath('data.type', 'voice')
            ->assertJsonPath('data.body', null)
            ->assertJsonPath('data.duration', 2);

        $message = Message::sole();
        $this->assertMatchesRegularExpression("#^chat/{$this->match->id}/[0-9a-f-]{36}\.m4a$#", $message->media_path);
        $this->assertSame(file_get_contents($this->fixture($fixture)), Storage::disk('local')->get($message->media_path));
    }

    public function test_a_non_audio_file_sent_as_voice_is_rejected(): void
    {
        $this->send($this->sender, ['type' => 'voice', 'voice' => $this->upload('note.m4a', $this->jpegWithGps()), 'duration' => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['voice' => 'Send the voice note as an M4A recording.']);

        $this->assertNothingStored();
    }

    public function test_media_fields_must_match_the_type(): void
    {
        $this->send($this->sender, ['type' => 'image', 'image' => $this->image(), 'body' => 'Caption'])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->send($this->sender, ['type' => 'text', 'body' => 'Hi', 'image' => $this->image()])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->send($this->sender, ['type' => 'text', 'body' => 'Hi', 'duration' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors('duration');
        $this->send($this->sender, ['type' => 'image', 'voice' => $this->voiceNote()])
            ->assertUnprocessable()->assertJsonValidationErrors(['image' => 'Choose a photo to send.', 'voice']);
        $this->send($this->sender, ['type' => 'voice', 'duration' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['voice' => 'Record a voice note first.']);

        $this->assertNothingStored();
    }

    public function test_both_members_can_fetch_the_media_with_their_tokens(): void
    {
        $image = $this->sendImage();
        $voice = Message::find($this->send($this->sender, ['type' => 'voice', 'voice' => $this->voiceNote(), 'duration' => 2])->json('data.id'));

        foreach ([$this->sender, $this->recipient] as $member) {
            $response = $this->fetchMedia($member, $image)
                ->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertEqualsCanonicalizing(
                ['private', 'max-age=31536000', 'immutable'],
                explode(', ', $response->headers->get('Cache-Control')),
            );
            $this->assertSame(Storage::disk('local')->get($image->media_path), $response->streamedContent());

            $this->fetchMedia($member, $voice)->assertOk()->assertHeader('Content-Type', 'audio/mp4');
        }

        $size = Storage::disk('local')->size($voice->media_path);
        $partial = $this->fetchMedia($this->recipient, $voice, headers: ['Range' => 'bytes=0-99'])
            ->assertStatus(206)
            ->assertHeader('Content-Type', 'audio/mp4')
            ->assertHeader('Content-Length', '100')
            ->assertHeader('Content-Range', "bytes 0-99/{$size}");
        $this->assertSame(substr(Storage::disk('local')->get($voice->media_path), 0, 100), $partial->streamedContent());
    }

    public function test_media_needs_a_token_and_membership(): void
    {
        $message = $this->sendImage();
        $outsider = User::factory()->create();
        $otherMatch = UserMatch::between($this->sender, $outsider);
        $foreign = Message::factory()->image()->between($otherMatch, $outsider)->create();

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson(route('matches.messages.media', [$this->match, $message]))->assertUnauthorized();
        $this->fetchMedia($outsider, $message)->assertNotFound();
        $this->fetchMedia($this->sender, $foreign)->assertNotFound();
    }

    public function test_media_needs_a_token_without_an_accept_header(): void
    {
        $message = $this->sendImage();

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->get(route('matches.messages.media', [$this->match, $message]))
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_media_is_unavailable_after_a_block(): void
    {
        $message = $this->sendImage();
        Block::factory()->create(['blocker_id' => $this->recipient->id, 'blocked_id' => $this->sender->id]);

        $this->fetchMedia($this->sender, $message)->assertNotFound();
        $this->fetchMedia($this->recipient, $message)->assertNotFound();
    }

    public function test_a_text_message_or_a_missing_file_has_no_media(): void
    {
        $text = Message::factory()->between($this->match, $this->sender)->create();
        $gone = Message::factory()->image()->between($this->match, $this->sender)->create();

        $this->fetchMedia($this->recipient, $text)->assertNotFound();
        $this->fetchMedia($this->recipient, $gone)->assertNotFound();
    }

    public function test_a_client_id_repeat_with_a_file_stores_one_file(): void
    {
        $clientId = (string) Str::uuid();

        $first = $this->send($this->sender, ['type' => 'image', 'image' => $this->image(), 'client_id' => $clientId])->assertCreated();
        $this->send($this->sender, ['type' => 'image', 'image' => $this->image(), 'client_id' => $clientId])
            ->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('messages', 1);
        $this->assertSame([Message::sole()->media_path], $this->storedFiles());
    }

    public function test_a_client_id_from_another_conversation_leaves_no_file(): void
    {
        $other = UserMatch::between($this->sender, User::factory()->create());
        $clientId = (string) Str::uuid();
        $this->send($this->sender, ['type' => 'text', 'body' => 'Hi', 'client_id' => $clientId], $other)->assertCreated();

        $this->send($this->sender, ['type' => 'image', 'image' => $this->image(), 'client_id' => $clientId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_id');

        $this->assertSame([], $this->storedFiles());
    }

    public function test_the_file_is_deleted_when_the_insert_fails(): void
    {
        Message::creating(fn (): never => throw new RuntimeException('Insert failed.'));

        $this->withoutExceptionHandling();
        $this->assertThrows(
            fn () => $this->send($this->sender, ['type' => 'image', 'image' => $this->image()]),
            RuntimeException::class,
            'Insert failed.',
        );

        $this->assertSame([], $this->storedFiles());
    }

    public function test_media_sends_have_their_own_lower_limit(): void
    {
        config(['chat.media_messages_per_minute' => 2]);
        $token = $this->tokenFor($this->sender);

        $this->send($this->sender, ['type' => 'text', 'body' => 'Before'], token: $token)->assertCreated();
        $this->send($this->sender, ['type' => 'image', 'image' => $this->image()], token: $token)->assertCreated();
        $this->send($this->sender, ['type' => 'voice', 'voice' => $this->voiceNote(), 'duration' => 2], token: $token)->assertCreated();
        $this->send($this->sender, ['type' => 'image', 'image' => $this->image()], token: $token)->assertTooManyRequests();
        $this->send($this->sender, ['type' => 'text', 'body' => 'After'], token: $token)->assertCreated();
    }

    public function test_a_text_file_renamed_jpg_is_rejected_and_nothing_is_stored(): void
    {
        $this->send($this->sender, ['type' => 'image', 'image' => $this->upload('photo.jpg', 'not an image')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'Choose a JPG, PNG or WebP photo.']);

        $this->assertNothingStored();
    }

    public function test_an_oversized_image_is_rejected(): void
    {
        $this->send($this->sender, ['type' => 'image', 'image' => $this->image()->size(9000)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'Photos can be up to 8 MB.']);
    }

    public function test_an_image_over_the_pixel_cap_is_rejected_and_nothing_is_stored(): void
    {
        config(['chat.image_max_side' => 32]);

        $this->send($this->sender, ['type' => 'image', 'image' => $this->image(33, 16)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'Photos can be up to 32 pixels on each side.']);

        $this->assertNothingStored();
    }

    public function test_an_oversized_voice_note_and_bad_durations_are_rejected(): void
    {
        $this->send($this->sender, ['type' => 'voice', 'voice' => UploadedFile::fake()->create('note.m4a', 3073, 'audio/mp4'), 'duration' => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['voice' => 'Voice notes can be up to 3 MB.']);
        $this->send($this->sender, ['type' => 'voice', 'voice' => $this->voiceNote(), 'duration' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['duration' => 'Record a voice note first.']);
        $this->send($this->sender, ['type' => 'voice', 'voice' => $this->voiceNote(), 'duration' => 500])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['duration' => 'Voice notes can be up to 2 minutes.']);
        $this->send($this->sender, ['type' => 'voice', 'voice' => $this->voiceNote()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['duration' => 'Record a voice note first.']);

        $this->assertNothingStored();
    }

    public function test_image_exif_is_stripped(): void
    {
        $upload = $this->upload('gps.jpg', $this->jpegWithGps());
        $this->assertSame('N', exif_read_data($upload->getRealPath())['GPSLatitudeRef'] ?? null);

        $this->send($this->sender, ['type' => 'image', 'image' => $upload])->assertCreated();

        $stored = Storage::disk('local')->path(Message::sole()->media_path);
        $this->assertArrayNotHasKey('GPSLatitudeRef', @exif_read_data($stored) ?: []);
        $this->assertStringNotContainsString('Exif', Storage::disk('local')->get(Message::sole()->media_path));
    }

    public function test_delete_media_for_removes_the_matchs_files(): void
    {
        $other = UserMatch::between($this->sender, User::factory()->create());
        $this->sendImage();
        $this->send($this->sender, ['type' => 'voice', 'voice' => $this->voiceNote(), 'duration' => 2])->assertCreated();
        $kept = $this->sendImage($other);

        Message::deleteMediaFor($this->match);

        $this->assertSame([$kept->media_path], $this->storedFiles());
    }
}
