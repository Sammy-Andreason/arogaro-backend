<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Events\MessagesRead;
use App\Http\Resources\MatchResource;
use Carbon\CarbonInterface;
use Database\Factories\UserMatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A mutual like. Stored once per pair, with the lower user id in `user_one_id`.
 */
#[Table('matches')]
#[Fillable(['user_one_id', 'user_two_id'])]
class UserMatch extends Model
{
    /** @use HasFactory<UserMatchFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_one_id' => 'integer',
            'user_two_id' => 'integer',
        ];
    }

    /**
     * Keep every pair canonical (lower id first) however the row is written.
     */
    protected static function booted(): void
    {
        static::saving(function (self $match): void {
            if ($match->user_one_id > $match->user_two_id) {
                [$match->user_one_id, $match->user_two_id] = [$match->user_two_id, $match->user_one_id];
            }
        });
    }

    /**
     * Find or create the single canonical match row for two members, whichever order they are given in.
     */
    public static function between(User $a, User $b): self
    {
        return static::firstOrCreate([
            'user_one_id' => min($a->id, $b->id),
            'user_two_id' => max($a->id, $b->id),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function userOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_one_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function userTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_two_id');
    }

    /**
     * The conversation of this match.
     *
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'match_id');
    }

    /**
     * The latest messages of the conversation, oldest first.
     *
     * @return Collection<int, Message>
     */
    public function latestMessages(int $count): Collection
    {
        return $this->messages()->orderByDesc('id')->limit($count)->get()->reverse()->values();
    }

    /**
     * One page of the conversation, paged by message id. Without `after`, the newest messages (older than `before`
     * when given), newest first; with `after`, the oldest messages newer than it, oldest first, so a client catching up
     * repeats the call with the last id until `has_more` is false.
     *
     * @return array{messages: Collection<int, Message>, has_more: bool}
     */
    public function messagesPage(?int $before, ?int $after, int $perPage): array
    {
        $query = $this->messages()->limit($perPage + 1);

        if ($after !== null) {
            $query->where('id', '>', $after)->orderBy('id');
        } else {
            $query->when($before, fn (Builder $messages, int $before) => $messages->where('id', '<', $before))->orderByDesc('id');
        }

        $messages = $query->get();

        return ['messages' => $messages->take($perPage), 'has_more' => $messages->count() > $perPage];
    }

    /**
     * Mark the messages a member has received in this match as read, up to and including a message id. Messages that
     * arrive after that id stay unread, so nothing is marked read before the member has seen it.
     *
     * When any message changed, the sender is told with {@see MessagesRead}.
     *
     * @return int how many messages were marked read
     */
    public function markReadBy(User $reader, int $upTo, CarbonInterface $at): int
    {
        $marked = $this->messages()
            ->unreadFor($reader)
            ->where('id', '<=', $upTo)
            ->update(['read_at' => $at]);

        if ($marked > 0) {
            MessagesRead::dispatch($this, $reader, $upTo, $at);
        }

        return $marked;
    }

    #[Scope]
    protected function involving(Builder $query, User $user): void
    {
        $query->whereAny(['user_one_id', 'user_two_id'], $user->id);
    }

    /**
     * The viewer's matches that are not hidden: both members are active and neither has blocked the other. A hidden
     * match is kept, and shows again once the member is reactivated or the block is removed.
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        $query->involving($viewer)
            ->whereHas('userOne', fn (Builder $member) => $member->where('status', AccountStatus::Active))
            ->whereHas('userTwo', fn (Builder $member) => $member->where('status', AccountStatus::Active))
            ->whereNotExists(fn (QueryBuilder $blocks) => $blocks->selectRaw('1')
                ->from('blocks')
                ->where(fn (QueryBuilder $pair) => $pair->whereColumn('blocks.blocker_id', 'matches.user_one_id')
                    ->whereColumn('blocks.blocked_id', 'matches.user_two_id'))
                ->orWhere(fn (QueryBuilder $pair) => $pair->whereColumn('blocks.blocker_id', 'matches.user_two_id')
                    ->whereColumn('blocks.blocked_id', 'matches.user_one_id')));
    }

    /**
     * The row for one pair of members, whichever order their ids are given in.
     */
    #[Scope]
    protected function forPair(Builder $query, int $aId, int $bId): void
    {
        $query->where('user_one_id', min($aId, $bId))->where('user_two_id', max($aId, $bId));
    }

    /**
     * Load what {@see MatchResource} shows: each match's other member, with their approved photos
     * and interests. The viewer's own photos and interests are not loaded.
     *
     * @param  Collection<int, self>  $matches
     */
    public static function loadCardsFor(Collection $matches, User $viewer): void
    {
        $matches->loadMissing(['userOne', 'userTwo']);
        $matches->map(fn (self $match): User => $match->otherUser($viewer))->load(['approvedPhotos', 'interests']);
    }

    /**
     * Set each match's `latestMessage` relation from its `messages_max_id` (selected with `withMax('messages', 'id')`),
     * in one query by id rather than through a latest-of-many relation that would recompute the maximum over every
     * conversation's history.
     *
     * @param  Collection<int, self>  $matches
     */
    public static function loadLatestMessagesFor(Collection $matches): void
    {
        $latestMessages = Message::findMany($matches->pluck('messages_max_id'))->keyBy('match_id');

        foreach ($matches as $match) {
            $match->setRelation('latestMessage', $latestMessages->get($match->id));
        }
    }

    public function otherUser(User $user): User
    {
        return $this->user_one_id === $user->id ? $this->userTwo : $this->userOne;
    }

    /**
     * The id of the member on the other side of the match from the given member, without loading either.
     */
    public function otherMemberId(int $memberId): int
    {
        return $this->user_one_id === $memberId ? $this->user_two_id : $this->user_one_id;
    }
}
