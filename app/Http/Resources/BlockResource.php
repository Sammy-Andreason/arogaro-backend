<?php

namespace App\Http\Resources;

use App\Models\Block;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A block as the member who made it sees it.
 *
 * @mixin Block
 */
class BlockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'member_id' => $this->blocked_id,
            'blocked_at' => $this->created_at->toIso8601String(),
        ];
    }
}
