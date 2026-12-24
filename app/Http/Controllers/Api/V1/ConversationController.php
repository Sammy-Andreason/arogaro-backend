<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PaginatedRequest;
use App\Http\Resources\ConversationResource;
use App\Models\UserMatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ConversationController extends Controller
{
    /**
     * The viewer's visible matches with at least one message, latest message first.
     */
    public function __invoke(PaginatedRequest $request): AnonymousResourceCollection
    {
        $viewer = $request->user();

        $conversations = UserMatch::visibleTo($viewer)
            ->has('messages')
            ->withCount(['messages as unread_count' => fn (Builder $messages) => $messages->unreadFor($viewer)])
            ->withMax('messages', 'id')
            ->orderByDesc('messages_max_id')
            ->paginate($request->perPage())
            ->withQueryString();

        UserMatch::loadLatestMessagesFor($conversations->getCollection());
        UserMatch::loadCardsFor($conversations->getCollection(), $viewer);

        return ConversationResource::collection($conversations);
    }
}
