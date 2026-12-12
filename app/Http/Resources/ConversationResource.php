<?php

namespace App\Http\Resources;

use App\Models\UserMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A match with messages, as the requesting member sees it in their chat list. The caller must load what
 * {@see UserMatch::loadCardsFor()} loads, the `unread_count` count, and set the `latestMessage` relation to the
 * conversation's newest message.
 *
 * @mixin UserMatch
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'match_id' => $this->id,
            'matched_at' => $this->created_at->toIso8601String(),
            'member' => MemberCardResource::make($this->otherUser($request->user())),
            'last_message' => MessageResource::make($this->latestMessage),
            'unread_count' => $this->unread_count,
        ];
    }
}
