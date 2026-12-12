<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Message;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessageMediaController extends Controller
{
    /**
     * Serve any message's image or voice note to staff, so a report's conversation can be judged. The route is in the
     * admin panel's authenticated group; there is no per-report scoping. Not bound through match visibility, because
     * report-and-block hides the match from its members. Not cached, so the file does not linger in a staff browser.
     */
    public function __invoke(Message $message): BinaryFileResponse
    {
        return $message->mediaResponse(cacheable: false);
    }
}
