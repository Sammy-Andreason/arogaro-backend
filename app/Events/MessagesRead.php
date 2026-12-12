<?php

namespace App\Events;

use App\Models\User;
use App\Models\UserMatch;
use Carbon\CarbonInterface;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells the other member of a match that the reader has read their messages up to a message id. A broadcaster
 * failure is reported and swallowed (ShouldRescue).
 */
class MessagesRead implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(
        public UserMatch $match,
        public User $reader,
        public int $upTo,
        public CarbonInterface $readAt,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(User::memberChannel($this->match->otherMemberId($this->reader->id)))];
    }

    public function broadcastAs(): string
    {
        return 'messages.read';
    }

    /**
     * @return array{match_id: int, reader_id: int, up_to: int, read_at: string}
     */
    public function broadcastWith(): array
    {
        return [
            'match_id' => $this->match->id,
            'reader_id' => $this->reader->id,
            'up_to' => $this->upTo,
            'read_at' => $this->readAt->toIso8601String(),
        ];
    }
}
