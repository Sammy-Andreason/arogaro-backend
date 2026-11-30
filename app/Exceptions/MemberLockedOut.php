<?php

namespace App\Exceptions;

use App\Models\User;
use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

/**
 * Thrown when a suspended or banned member tries to sign in or use the API.
 * Refusals are expected traffic, so it is never reported to the error log.
 */
class MemberLockedOut extends Exception implements ShouldntReport
{
    public function __construct(private readonly User $member)
    {
        parent::__construct($member->status->signInRefusal() ?? '');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'status' => $this->member->status->value], 403);
    }
}
