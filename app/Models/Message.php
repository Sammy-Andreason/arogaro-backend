<?php

namespace App\Models;

use App\Enums\MessageType;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message in the conversation of a match: text, an image or a voice note.
 *
 * The sender is the acting member, so it is not mass assignable: send through {@see User::sendMessage()}.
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
     * One page of a match's conversation, paged by message id. With no cursor or `before`, the newest messages older
     * than the cursor, newest first; with `after`, the oldest messages newer than the cursor, oldest first, so a client
     * catching up repeats the call with the last id until `has_more` is false.
     *
     * @return array{messages: Collection<int, self>, has_more: bool}
     */
    public static function pageOf(UserMatch $match, ?int $before, ?int $after, int $perPage): array
    {
        $query = $match->messages()->limit($perPage + 1);

        if ($after !== null) {
            $query->where('id', '>', $after)->orderBy('id');
        } elseif ($before !== null) {
            $query->where('id', '<', $before)->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }

        $messages = $query->get();

        return ['messages' => $messages->take($perPage), 'has_more' => $messages->count() > $perPage];
    }

    /**
     * Messages the reader has not read yet: sent by someone else, with no `read_at`.
     */
    #[Scope]
    protected function unreadFor(Builder $query, User $reader): void
    {
        $query->where('sender_id', '!=', $reader->id)->whereNull('read_at');
    }
}
