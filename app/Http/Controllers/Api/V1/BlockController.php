<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBlockRequest;
use App\Http\Resources\BlockResource;
use Illuminate\Http\JsonResponse;

class BlockController extends Controller
{
    /**
     * Block a member. The first block returns 201; a repeat returns the stored block with 200. Onboarded members only
     * (see EnsureMemberIsOnboarded).
     */
    public function __invoke(StoreBlockRequest $request): JsonResponse
    {
        $block = $request->user()->block($request->integer('member_id'));

        return BlockResource::make($block)
            ->response()
            ->setStatusCode($block->wasRecentlyCreated ? 201 : 200);
    }
}
