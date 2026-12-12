<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListMessagesRequest;
use App\Http\Requests\Api\V1\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\UserMatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MessageController extends Controller
{
    /**
     * One page of the conversation, with `meta.has_more`.
     */
    public function index(ListMessagesRequest $request, UserMatch $conversation): AnonymousResourceCollection
    {
        $page = $conversation->messagesPage(
            $request->integer('before') ?: null,
            $request->integer('after') ?: null,
            $request->perPage(),
        );

        return MessageResource::collection($page['messages'])->additional(['meta' => ['has_more' => $page['has_more']]]);
    }

    /**
     * Send a message: 201 when new, 200 with the stored message for a repeated `client_id`.
     */
    public function store(StoreMessageRequest $request, UserMatch $conversation): JsonResponse
    {
        $type = $request->enum('type', MessageType::class);

        $message = $request->user()->sendMessage(
            $conversation,
            $type,
            $request->validated('body'),
            match ($type) {
                MessageType::Image => $request->file('image'),
                MessageType::Voice => $request->file('voice'),
                MessageType::Text => null,
            },
            $type === MessageType::Voice ? $request->integer('duration') : null,
            $request->validated('client_id'),
        );

        return MessageResource::make($message)
            ->response()
            ->setStatusCode($message->wasRecentlyCreated ? 201 : 200);
    }
}
