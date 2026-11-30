<?php

namespace App\Notifications;

use App\Notifications\Channels\SmsChannel;
use Illuminate\Notifications\Notification;

class OneTimeCode extends Notification
{
    public function __construct(public readonly string $code) {}

    /**
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toSms(object $notifiable): string
    {
        return sprintf('Your AroGaro code is %s. It expires in %d minutes.', $this->code, config('otp.ttl_minutes'));
    }
}
