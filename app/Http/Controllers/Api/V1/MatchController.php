<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PaginatedRequest;
use App\Http\Resources\MatchResource;
use App\Models\UserMatch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MatchController extends Controller
{
    /**
     * The viewer's visible matches, newest first, each with the other member's public card. Matches with banned or
     * suspended members, or across a block, are left out (see UserMatch::visibleTo).
     */
    public function __invoke(PaginatedRequest $request): AnonymousResourceCollection
    {
        $viewer = $request->user();

        $matches = UserMatch::visibleTo($viewer)
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        UserMatch::loadCardsFor($matches->getCollection(), $viewer);

        return MatchResource::collection($matches);
    }
}
