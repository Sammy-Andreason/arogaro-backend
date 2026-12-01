<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SwipeAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSwipeRequest;
use App\Http\Resources\MatchResource;
use App\Models\UserMatch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

class SwipeController extends Controller
{
    /**
     * Record the member's swipe on another member. The first swipe on a pair is final: a repeat returns the stored
     * action with 200, and only a first swipe returns 201. Onboarded members only (see EnsureMemberIsOnboarded).
     */
    public function __invoke(StoreSwipeRequest $request): JsonResponse
    {
        $result = $request->user()->swipeOn(
            $request->integer('target_id'),
            $request->enum('action', SwipeAction::class),
        );

        $match = $result['match'];

        if ($match !== null) {
            $target = $result['target'];
            $match->setRelation($match->user_one_id === $target->id ? 'userOne' : 'userTwo', $target);
            UserMatch::loadCardsFor(new Collection([$match]), $request->user());
        }

        return response()->json([
            'data' => [
                'target_id' => $result['swipe']->target_id,
                'action' => $result['swipe']->action->value,
                'matched' => $match !== null,
                'match' => $match === null ? null : MatchResource::make($match),
            ],
        ], $result['created'] ? 201 : 200);
    }
}
