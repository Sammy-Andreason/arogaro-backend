<?php

namespace App\Models;

use App\Enums\AccountStatus;
use Database\Factories\UserMatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    public function otherUser(User $user): User
    {
        return $this->user_one_id === $user->id ? $this->userTwo : $this->userOne;
    }
}
