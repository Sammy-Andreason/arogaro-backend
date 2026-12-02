<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A report as its reporter sees it. Staff fields (resolver, resolution note, resolved time) are never included.
 *
 * @mixin Report
 */
class MemberReportResource extends JsonResource
{
    /**
     * @param  bool  $blocked  whether the reporter now has a block on the reported member
     */
    public function __construct(Report $resource, private readonly bool $blocked)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'member_id' => $this->reported_id,
            'reason' => $this->reason,
            'status' => $this->status,
            'created_at' => $this->created_at->toIso8601String(),
            'blocked' => $this->blocked,
        ];
    }
}
