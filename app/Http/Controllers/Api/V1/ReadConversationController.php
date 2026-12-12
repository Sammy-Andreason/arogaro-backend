<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReadConversationRequest;
use App\Models\UserMatch;
use Illuminate\Http\JsonResponse;

class ReadConversationController extends Controller
{
    /**
     * Mark the messages the caller received up to `up_to` as read, and return how many stay unread.
     */
    public function __invoke(ReadConversationRequest $request, UserMatch $conversation): JsonResponse
    {
        $reader = $request->user();
        $upTo = $request->integer('up_to');
        $readAt = now();

        $conversation->markReadBy($reader, $upTo, $readAt);

        return response()->json(['data' => [
            'match_id' => $conversation->id,
            'up_to' => $upTo,
            'read_at' => $readAt->toIso8601String(),
            'unread_count' => $conversation->messages()->unreadFor($reader)->count(),
        ]]);
    }
}
