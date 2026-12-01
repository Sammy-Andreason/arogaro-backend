<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DiscoverRequest;
use App\Http\Resources\MemberCardResource;
use App\Models\Setting;
use App\Models\User;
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

        $weights = Setting::matchWeights();
        $viewer->load('interests:id');

        $ranked = User::inDeckOf($viewer)
            ->orderByRaw('case when last_active_at is null then 1 else 0 end')
            ->orderByDesc('last_active_at')
            ->orderBy('id')
            ->limit(config('matching.candidate_pool'))
            ->with('interests:id')
            ->get()
            ->each(fn (User $candidate) => $candidate->setAttribute('match', $viewer->matchScoreFor($candidate, $weights)))
            ->sortByDesc('match')
            ->values();

        $page = (int) $request->validated('page', 1);
        $perPage = (int) $request->validated('per_page', config('matching.per_page'));

        $paginator = new LengthAwarePaginator(
            $ranked->forPage($page, $perPage)->values(),
            $ranked->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $paginator->getCollection()->load(['approvedPhotos', 'interests']);

        return MemberCardResource::collection($paginator);
    }
}
