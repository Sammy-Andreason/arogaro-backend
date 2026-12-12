<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\UserMatch;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessageMediaController extends Controller
{
    /**
     * Serve a message's image or voice note to a member of the conversation. A `BinaryFileResponse` answers `Range`
     * requests with 206 (iOS audio playback asks for byte ranges), which `Storage::response()` does not. The URL is
     * stable and the bytes never change, so the client may cache them for good.
     */
    public function __invoke(UserMatch $conversation, int $message): BinaryFileResponse
    {
        $message = $conversation->messages()->whereNotNull('media_path')->findOrFail($message);
        $path = Message::mediaDisk()->path($message->media_path);

        abort_unless(is_file($path), 404);

        return response()
            ->file($path, ['Content-Type' => $message->type->contentType()])
            ->setPrivate()
            ->setMaxAge(31536000)
            ->setImmutable();
    }
}
