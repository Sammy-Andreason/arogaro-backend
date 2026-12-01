<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PaginatedRequest;
use App\Http\Resources\MemberCardResource;
use App\Models\Setting;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

class DiscoverController extends Controller
{
    /**
     * The viewer's deck: the most recently active members who pass the hard filters, ranked by match score and
     * paginated. Onboarded viewers only (see EnsureMemberIsOnboarded). The ranking is recomputed on every request.
     */
    public function __invoke(PaginatedRequest $request): AnonymousResourceCollection
    {
        $viewer = $request->user();

        $ranked = $viewer->rankedDeck(Setting::matchWeights());

        $page = $request->integer('page', 1);
        $perPage = $request->integer('per_page', config('matching.per_page'));

        return MemberCardResource::collection(new LengthAwarePaginator(
            $ranked->forPage($page, $perPage)->values()->load('approvedPhotos'),
            $ranked->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        ));
    }
}
