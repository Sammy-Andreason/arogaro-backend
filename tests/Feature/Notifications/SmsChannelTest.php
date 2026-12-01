<?php

namespace Tests\Feature\Notifications;

use App\Notifications\Channels\SmsChannel;
use App\Notifications\OneTimeCode;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class SmsChannelTest extends TestCase
{
    private function sendCode(): void
    {
        (new SmsChannel)->send(
            (new AnonymousNotifiable)->route('sms', '+97517123456'),
            new OneTimeCode('123456'),
        );
    }

    public function test_log_driver_logs_the_message(): void
    {
        Log::spy();

        $this->sendCode();

        Log::shouldHaveReceived('info')->with('SMS', [
            'to' => '+97517123456',
            'message' => 'Your AroGaro code is 123456. It expires in 5 minutes.',
        ])->once();
    }

    public function test_log_driver_refuses_in_production(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('refusing to log sign-in codes in production');

        $this->sendCode();
    }

    public function test_unknown_driver_is_rejected(): void
    {
        config(['otp.sms_driver' => 'carrier-pigeon']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unknown SMS driver');

        $this->sendCode();
    }

    public function test_missing_route_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Notification has no SMS route.');

        (new SmsChannel)->send(new AnonymousNotifiable, new OneTimeCode('123456'));
    }
}
