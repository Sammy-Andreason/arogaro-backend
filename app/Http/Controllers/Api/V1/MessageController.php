<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListMessagesRequest;
use App\Http\Requests\Api\V1\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Message;
use App\Models\UserMatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * The conversation of a match. `{match}` resolves only to a match visible to the caller (see AppServiceProvider), so
 * anyone else gets 404 "This conversation isn't available." Onboarded members only.
 */
class MessageController extends Controller
{
    /**
     * One page of messages, paged by id (see Message::pageOf), with `meta.has_more`.
     */
    public function index(ListMessagesRequest $request, UserMatch $match): AnonymousResourceCollection
    {
        $page = Message::pageOf(
            $match,
            $request->has('before') ? $request->integer('before') : null,
            $request->has('after') ? $request->integer('after') : null,
            $request->perPage(),
        );

        return MessageResource::collection($page['messages'])->additional(['meta' => ['has_more' => $page['has_more']]]);
    }

    /**
     * Send a message. 201 for a new message; a repeated `client_id` returns the stored message with 200.
     *
     * @throws ValidationException when the `client_id` was already used for a message in another match
     */
    public function store(StoreMessageRequest $request, UserMatch $match): JsonResponse
    {
        $message = $request->user()->sendMessage(
            $match,
            $request->enum('type', MessageType::class),
            $request->validated('body'),
            clientId: $request->validated('client_id'),
        );

        if ($message->match_id !== $match->id) {
            throw ValidationException::withMessages(['client_id' => 'This message was already sent in another conversation.']);
        }

        return MessageResource::make($message)
            ->response()
            ->setStatusCode($message->wasRecentlyCreated ? 201 : 200);
    }
}
