<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PaginatedRequest;
use App\Http\Resources\ConversationResource;
use App\Models\Message;
use App\Models\UserMatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ConversationController extends Controller
{
    /**
     * The viewer's visible matches with at least one message, latest message first. Each page's latest messages are
     * then loaded by id from `messages_max_id`, rather than through a latest-of-many relation that would recompute
     * the maximum over every conversation's history.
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

        $latestMessages = Message::findMany($conversations->pluck('messages_max_id'))->keyBy('match_id');
        $conversations->each(fn (UserMatch $match): UserMatch => $match->setRelation('latestMessage', $latestMessages->get($match->id)));

        UserMatch::loadCardsFor($conversations->getCollection(), $viewer);

        return ConversationResource::collection($conversations);
    }
}
