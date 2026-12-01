<?php

namespace App\Http\Resources;

use App\Models\UserMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A match as the requesting member sees it: when it happened and the other member's public card. The caller must load
 * `approvedPhotos` and `interests` on the other member: without photos the card has no `photos` key, and interests
 * would lazy-load per match.
 *
 * @mixin UserMatch
 */
class MatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'matched_at' => $this->created_at->toIso8601String(),
            'member' => MemberCardResource::make($this->otherUser($request->user())),
        ];
    }
}
