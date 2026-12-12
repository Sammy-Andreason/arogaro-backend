<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

/**
 * Thrown when a member reaches a conversation they cannot use: an unknown match, someone else's match, or a match
 * hidden by a block, ban or suspension. All of these look the same to the member, so nothing about the match leaks.
 * Refusals are expected traffic, so it is never reported to the error log.
 */
class ConversationUnavailable extends Exception implements ShouldntReport
{
    /**
     * @var string
     */
    protected $message = "This conversation isn't available.";

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 404);
    }
}
