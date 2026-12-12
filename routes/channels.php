<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/**
 * Each member's private channel: only that member may subscribe.
 */
Broadcast::channel('members.{id}', fn (User $user, int $id): bool => $user->id === $id);
