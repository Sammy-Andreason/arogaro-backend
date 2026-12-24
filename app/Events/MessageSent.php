<?php

namespace App\Events;

use App\Models\Message;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells the recipient a message has arrived. The payload is thin: the client fetches the message over HTTP. Sent
 * synchronously; a broadcaster failure is reported and swallowed (ShouldRescue), so it never fails the send.
 */
class MessageSent implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(public Message $message) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(User::memberChannel($this->message->match->otherMemberId($this->message->sender_id)))];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /**
     * @return array{id: int, match_id: int, sender_id: int}
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'match_id' => $this->message->match_id,
            'sender_id' => $this->message->sender_id,
        ];
    }
}
