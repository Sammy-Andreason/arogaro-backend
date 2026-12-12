<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReadConversationRequest;
use App\Models\UserMatch;
use Illuminate\Http\JsonResponse;

class ReadConversationController extends Controller
{
    /**
     * Mark the messages the caller received in this match as read, up to and including `up_to`. Returns how many stay
     * unread (those that arrived after `up_to`). `{match}` resolves only to a match visible to the caller. Onboarded
     * members only.
     */
    public function __invoke(ReadConversationRequest $request, UserMatch $match): JsonResponse
    {
        $reader = $request->user();
        $upTo = $request->integer('up_to');
        $readAt = now();

        $match->markReadBy($reader, $upTo);

        return response()->json(['data' => [
            'match_id' => $match->id,
            'up_to' => $upTo,
            'read_at' => $readAt->toIso8601String(),
            'unread_count' => $match->messages()->unreadFor($reader)->count(),
        ]]);
    }
}
