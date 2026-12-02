<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReportReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReportRequest;
use App\Http\Resources\MemberReportResource;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    /**
     * Report a member. A new report returns 201; a repeat while the earlier report with the same reason is still open
     * returns it with 200. Onboarded members only (see EnsureMemberIsOnboarded), limited per hour (`reports` limiter).
     */
    public function __invoke(StoreReportRequest $request): JsonResponse
    {
        $member = $request->user();

        $report = $member->report(
            $request->integer('member_id'),
            $request->enum('reason', ReportReason::class),
            $request->input('details'),
            $request->boolean('block'),
        );

        $blocked = $request->boolean('block') || $member->hasBlocked($report->reported_id);

        return (new MemberReportResource($report, $blocked))
            ->response()
            ->setStatusCode($report->wasRecentlyCreated ? 201 : 200);
    }
}
