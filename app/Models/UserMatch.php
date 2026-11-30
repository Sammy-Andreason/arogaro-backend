<?php

namespace App\Models;

use Database\Factories\UserMatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function otherUser(User $user): User
    {
        return $this->user_one_id === $user->id ? $this->userTwo : $this->userOne;
    }
}
