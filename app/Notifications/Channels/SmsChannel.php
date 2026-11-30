<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Delivers a notification's text message. This is the single place to change when an SMS provider is chosen.
 */
class SmsChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        $phone = $notifiable->routeNotificationFor('sms', $notification);

        if (! is_string($phone) || $phone === '') {
            throw new RuntimeException('Notification has no SMS route.');
        }

        $message = $notification->toSms($notifiable);

        match (config('otp.sms_driver')) {
            'log' => $this->log($phone, $message),
            default => throw new RuntimeException('Unknown SMS driver.'),
        };
    }

    private function log(string $phone, string $message): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('No SMS provider is configured; refusing to log sign-in codes in production.');
        }

        Log::info('SMS', ['to' => $phone, 'message' => $message]);
    }
}
