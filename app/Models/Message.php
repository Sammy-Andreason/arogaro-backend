<?php

namespace App\Models;

use App\Enums\MessageType;
use App\Support\ImageReencoder;
use Database\Factories\MessageFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One message in the conversation of a match: text, an image or a voice note.
 *
 * The sender is the acting member, so it is not mass assignable: send through {@see User::sendMessage()}. Image and
 * voice files live on the private {@see Message::mediaDisk()} under {@see Message::mediaDirectory()}. Members reach them
 * through `matches.messages.media`, and staff through `filament.admin.messages.media` for a reported pair.
 */
#[Fillable(['match_id', 'type', 'body', 'media_path', 'duration', 'client_id'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'match_id' => 'integer',
            'sender_id' => 'integer',
            'type' => MessageType::class,
            'duration' => 'integer',
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<UserMatch, $this>
     */
    public function match(): BelongsTo
    {
        return $this->belongsTo(UserMatch::class, 'match_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Messages the reader has not read yet: sent by someone else, with no `read_at`.
     */
    #[Scope]
    protected function unreadFor(Builder $query, User $reader): void
    {
        $query->where('sender_id', '!=', $reader->id)->whereNull('read_at');
    }

    /**
     * The token-gated URL of the image or voice note, or null for a text message. Built on `app.url`, like photo URLs,
     * so a request that reached the app over plain HTTP or on an internal host still gets the public HTTPS link.
     */
    public function mediaUrl(): ?string
    {
        if ($this->media_path === null) {
            return null;
        }

        return rtrim(config('app.url'), '/').route('matches.messages.media', [$this->match_id, $this->id], absolute: false);
    }

    /**
     * The image or voice note as a file download. A `BinaryFileResponse` answers `Range` requests with 206 (iOS audio
     * playback asks for byte ranges), which `Storage::response()` does not. The bytes never change, so a cacheable
     * response is privately cacheable for good; otherwise the browser is told not to store it. `nosniff` keeps a
     * browser from reading a member-supplied file as anything but its declared type.
     *
     * @throws NotFoundHttpException When the message has no media or its file is missing.
     */
    public function mediaResponse(bool $cacheable): BinaryFileResponse
    {
        abort_if($this->media_path === null, 404);

        $path = self::mediaDisk()->path($this->media_path);

        abort_unless(is_file($path), 404);

        $response = response()
            ->file($path, ['Content-Type' => $this->type->contentType(), 'X-Content-Type-Options' => 'nosniff'])
            ->setPrivate();

        if ($cacheable) {
            return $response->setMaxAge(31536000)->setImmutable();
        }

        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /**
     * The private disk that holds message images and voice notes.
     */
    public static function mediaDisk(): Filesystem
    {
        return Storage::disk('local');
    }

    /**
     * Insert the sender's message in the match, storing its image (re-encoded as a metadata-free JPEG) or voice note
     * first. A repeated `clientId` returns the sender's first message with `wasRecentlyCreated` false: a retry that
     * carries a file finds it before anything is stored, and one that loses the insert race has its new file deleted, so
     * no file outlives its row. Without a `clientId` every call inserts, because null never collides in the unique index.
     * The `clientId` is stored lower-cased (iOS sends UUIDs in upper case, and databases differ on whether case counts
     * for uniqueness), so a retry in either case finds the same message.
     *
     * Text needs a body; an image needs a file; a voice note needs a file and a duration of 1 to `chat.voice_max_seconds`
     * seconds. Only text keeps a body and only a voice note keeps a duration. Whether the sender may write in the match
     * is the caller's check (see {@see User::sendMessage()}).
     *
     * The insert is not wrapped in a transaction: a unique violation inside one aborts it on Postgres, and the re-read
     * of the first message would then fail.
     *
     * @throws InvalidArgumentException When the content the type needs is missing (the request validates it first, so
     *                                  this is a programming error).
     * @throws ValidationException When the image cannot be read or is too large, or the `clientId` was already used for
     *                             a message in another match.
     */
    public static function createWithMedia(
        User $sender,
        UserMatch $match,
        MessageType $type,
        ?string $body,
        ?UploadedFile $file,
        ?int $duration,
        ?string $clientId,
    ): self {
        self::ensureHasContent($type, $body, $file, $duration);

        $clientId = $clientId === null ? null : strtolower($clientId);

        $message = $file !== null && $clientId !== null
            ? $sender->messagesSent()->where('client_id', $clientId)->first()
            : null;

        if ($message === null) {
            $mediaPath = $type->hasMedia() ? self::storeMedia($match, $type, $file) : null;

            try {
                $message = $sender->messagesSent()->createOrFirst(['client_id' => $clientId], [
                    'match_id' => $match->id,
                    'type' => $type,
                    'body' => $type->hasMedia() ? null : $body,
                    'media_path' => $mediaPath,
                    'duration' => $type === MessageType::Voice ? $duration : null,
                ]);
            } finally {
                if ($mediaPath !== null && ! $message?->wasRecentlyCreated) {
                    self::mediaDisk()->delete($mediaPath);
                }
            }
        }

        if ($message->match_id !== $match->id) {
            throw ValidationException::withMessages(['client_id' => 'This message was already sent in another conversation.']);
        }

        return $message;
    }

    /**
     * @throws InvalidArgumentException When the type's body, file or duration is missing, or a voice duration is out of
     *                                  range.
     */
    private static function ensureHasContent(MessageType $type, ?string $body, ?UploadedFile $file, ?int $duration): void
    {
        $hasContent = match ($type) {
            MessageType::Text => $body !== null && trim($body) !== '',
            MessageType::Image => $file !== null,
            MessageType::Voice => $file !== null && $duration !== null && $duration >= 1 && $duration <= config('chat.voice_max_seconds'),
        };

        if (! $hasContent) {
            throw new InvalidArgumentException("The {$type->value} message is missing its content.");
        }
    }

    /**
     * The directory on the media disk that holds the files of a match's conversation.
     */
    public static function mediaDirectory(int $matchId): string
    {
        return "chat/{$matchId}";
    }

    /**
     * Store an image (re-encoded) or a voice note (streamed as uploaded) for a message in the match, and return its path
     * on the media disk.
     *
     * @throws ValidationException When the image cannot be read or is too large.
     */
    private static function storeMedia(UserMatch $match, MessageType $type, UploadedFile $file): string
    {
        $directory = self::mediaDirectory($match->id);
        $name = Str::uuid().'.'.$type->extension();

        $stored = $type === MessageType::Image
            ? self::mediaDisk()->put("{$directory}/{$name}", ImageReencoder::toJpeg(
                $file,
                config('chat.image_stored_max_side'),
                config('chat.image_jpeg_quality'),
                $type->value,
                config('chat.image_max_side') ** 2,
            ))
            : self::mediaDisk()->putFileAs($directory, $file, $name) !== false;

        if (! $stored) {
            throw new RuntimeException('The message media could not be stored.');
        }

        return "{$directory}/{$name}";
    }

    /**
     * Delete every media file of the match's conversation. Call it before deleting a member: the database cascade
     * removes the rows without model events.
     */
    public static function deleteMediaFor(UserMatch $match): void
    {
        self::mediaDisk()->deleteDirectory(self::mediaDirectory($match->id));
    }
}
