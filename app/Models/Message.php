<?php

namespace App\Models;

use App\Enums\MessageType;
use App\Support\ImageReencoder;
use Database\Factories\MessageFactory;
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
use RuntimeException;

/**
 * One message in the conversation of a match: text, an image or a voice note.
 *
 * The sender is the acting member, so it is not mass assignable: send through {@see User::sendMessage()}. Image and
 * voice files live on the private `local` disk under `chat/{matchId}/` and are served only by
 * `matches.messages.media`.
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
     * The token-gated URL of the image or voice note, or null for a text message.
     */
    public function mediaUrl(): ?string
    {
        return $this->media_path === null ? null : route('matches.messages.media', [$this->match_id, $this->id]);
    }

    /**
     * The `Content-Type` the media is served with: JPEG for images (they are re-encoded), MP4 audio for voice notes
     * whatever container brand the recorder wrote.
     */
    public function mediaContentType(): ?string
    {
        return match ($this->type) {
            MessageType::Image => 'image/jpeg',
            MessageType::Voice => 'audio/mp4',
            MessageType::Text => null,
        };
    }

    /**
     * Store an image (re-encoded as a metadata-free JPEG) or a voice note (as uploaded) for a message in the match, and
     * return its path on the `local` disk.
     *
     * @throws ValidationException When the image cannot be decoded.
     */
    public static function storeMedia(UserMatch $match, MessageType $type, UploadedFile $file): string
    {
        [$contents, $extension] = match ($type) {
            MessageType::Image => [ImageReencoder::toJpeg($file, config('chat.image_stored_max_side'), config('chat.image_jpeg_quality')), 'jpg'],
            MessageType::Voice => [$file->get(), 'm4a'],
            MessageType::Text => throw new RuntimeException('A text message has no media.'),
        };

        $path = "chat/{$match->id}/".Str::uuid().".{$extension}";

        if (! Storage::disk('local')->put($path, $contents)) {
            throw new RuntimeException('The message media could not be stored.');
        }

        return $path;
    }

    /**
     * Delete every media file of the match's conversation. Call it before deleting a member: the database cascade
     * removes the rows without model events.
     */
    public static function deleteMediaFor(UserMatch $match): void
    {
        Storage::disk('local')->deleteDirectory("chat/{$match->id}");
    }
}
