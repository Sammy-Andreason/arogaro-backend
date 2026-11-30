<?php

namespace App\Models;

use App\Enums\SwipeAction;
use Database\Factories\SwipeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One member's like or pass on another member.
 */
#[Fillable(['target_id', 'action'])]
class Swipe extends Model
{
    /** @use HasFactory<SwipeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => SwipeAction::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function swiper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'swiper_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }
}
