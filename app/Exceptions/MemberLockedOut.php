<?php

namespace App\Exceptions;

use App\Models\User;
use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Thrown when a suspended or banned member tries to sign in or use the API.
 */
class MemberLockedOut extends Exception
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
