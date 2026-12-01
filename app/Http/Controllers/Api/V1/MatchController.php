<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListMatchesRequest;
use App\Http\Resources\MatchResource;
use App\Models\UserMatch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MatchController extends Controller
{
    /**
     * The viewer's visible matches, newest first, each with the other member's public card. Matches with banned or
     * suspended members, or across a block, are left out (see UserMatch::visibleTo).
     */
    public function __invoke(ListMatchesRequest $request): AnonymousResourceCollection
    {
        $matches = UserMatch::visibleTo($request->user())
            ->latest()
            ->orderByDesc('id')
            ->with(['userOne.approvedPhotos', 'userOne.interests', 'userTwo.approvedPhotos', 'userTwo.interests'])
            ->paginate($request->integer('per_page', config('matching.per_page')))
            ->withQueryString();

        return MatchResource::collection($matches);
    }
}
