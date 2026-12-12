<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserMatch;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessageMediaController extends Controller
{
    /**
     * Serve a message's image or voice note to a member of the conversation. A `BinaryFileResponse` answers `Range`
     * requests with 206 (iOS audio playback asks for byte ranges), which `Storage::response()` does not.
     */
    public function __invoke(UserMatch $conversation, int $message): BinaryFileResponse
    {
        $message = $conversation->messages()->whereNotNull('media_path')->findOrFail($message);

        abort_unless(Storage::disk('local')->exists($message->media_path), 404);

        return response()
            ->file(Storage::disk('local')->path($message->media_path), ['Content-Type' => $message->mediaContentType()])
            ->setPrivate();
    }
}
