<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\Report;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessageMediaController extends Controller
{
    /**
     * Serve a message's image or voice note to staff, so a report's conversation can be judged: only when either member
     * of the message's match has reported the other, else 404. The route is in the admin panel's authenticated group.
     * Not bound through match visibility, because report-and-block hides the match from its members. Not cached, so the
     * file does not linger in a staff browser.
     */
    public function __invoke(Message $message): BinaryFileResponse
    {
        abort_unless(Report::existsBetweenMembersOf($message->match), 404);

        return $message->mediaResponse(cacheable: false);
    }
}
