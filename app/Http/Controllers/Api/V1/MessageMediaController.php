<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\UserMatch;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessageMediaController extends Controller
{
    /**
     * Serve a message's image or voice note to a member of the conversation, with `Range` support and private
     * caching (see {@see Message::mediaResponse()}). The URL is stable, so the client may cache by it.
     */
    public function __invoke(UserMatch $conversation, int $message): BinaryFileResponse
    {
        return $conversation->messages()->whereNotNull('media_path')->findOrFail($message)->mediaResponse();
    }
}
