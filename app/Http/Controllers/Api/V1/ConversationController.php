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
     * The viewer's visible matches that have at least one message, latest message first, each with the other member's
     * card, the latest message and how many messages the viewer has not read. Onboarded members only.
     */
    public function __invoke(PaginatedRequest $request): AnonymousResourceCollection
    {
        $viewer = $request->user();

        $conversations = UserMatch::visibleTo($viewer)
            ->has('messages')
            ->with('latestMessage')
            ->withCount(['messages as unread_count' => fn (Builder $messages) => $messages->unreadFor($viewer)])
            ->orderByDesc(Message::select('id')->whereColumn('match_id', 'matches.id')->orderByDesc('id')->limit(1))
            ->paginate($request->perPage())
            ->withQueryString();

        UserMatch::loadCardsFor($conversations->getCollection(), $viewer);

        return ConversationResource::collection($conversations);
    }
}
