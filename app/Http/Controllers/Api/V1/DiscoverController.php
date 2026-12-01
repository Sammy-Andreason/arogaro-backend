<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DiscoverRequest;
use App\Http\Resources\MemberCardResource;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

class DiscoverController extends Controller
{
    /**
     * The viewer's deck: the most recently active members who pass the hard filters, ranked by match score and
     * paginated. The ranking is recomputed on every request.
     */
    public function __invoke(DiscoverRequest $request): AnonymousResourceCollection|JsonResponse
    {
        $viewer = $request->user();

        if (! $viewer->isOnboarded()) {
            return response()->json(['message' => 'Finish your profile to see matches.'], 409);
        }

        $ranked = $viewer->rankedDeck(Setting::matchWeights());

        $page = (int) $request->validated('page', 1);
        $perPage = (int) $request->validated('per_page', config('matching.per_page'));

        $paginator = new LengthAwarePaginator(
            $ranked->forPage($page, $perPage)->values(),
            $ranked->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $paginator->getCollection()->load('approvedPhotos');

        return MemberCardResource::collection($paginator);
    }
}
