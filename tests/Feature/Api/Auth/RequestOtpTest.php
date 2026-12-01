<?php

namespace Tests\Feature\Api\Auth;

use App\Enums\OtpVerification;
use App\Models\PhoneOtp;
use App\Models\User;
use App\Notifications\OneTimeCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RequestOtpTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+97517123456';

    private const SENT = ['message' => 'Code sent.', 'expires_in' => 300, 'resend_in' => 60];

    private function requestCode(string $phone = '17123456'): TestResponse
    {
        return $this->postJson(route('auth.otp.request'), ['phone' => $phone]);
    }

    public function test_sends_code_to_normalized_phone(): void
    {
        $this->freezeSecond();
        Notification::fake();

        $this->requestCode('17 12 34 56')
            ->assertStatus(202)
            ->assertExactJson(self::SENT);

        Notification::assertSentOnDemand(
            OneTimeCode::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['sms'] === self::PHONE,
        );
        $this->assertDatabaseCount('phone_otps', 1);
        $this->assertDatabaseHas('phone_otps', ['phone' => self::PHONE]);
    }

    public function test_sent_code_verifies(): void
    {
        Notification::fake();

        $this->requestCode()->assertStatus(202);

        $code = null;
        Notification::assertSentOnDemand(OneTimeCode::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        $this->assertSame(OtpVerification::Verified, PhoneOtp::attempt(self::PHONE, $code));
    }

    public function test_rejects_invalid_phone(): void
    {
        Notification::fake();

        $this->requestCode('02123456')
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');

        Notification::assertNothingSent();
        $this->assertDatabaseCount('phone_otps', 0);
    }

    public function test_non_string_phone_returns_422(): void
    {
        $this->postJson(route('auth.otp.request'), ['phone' => ['17123456']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    public function test_second_request_within_cooldown_is_refused(): void
    {
        $this->freezeSecond();
        Notification::fake();

        $this->requestCode()->assertStatus(202);

        $this->requestCode()
            ->assertStatus(429)
            ->assertHeader('Retry-After', '60')
            ->assertExactJson(['message' => 'Please wait before requesting another code.', 'resend_in' => 60]);

        Notification::assertSentOnDemandTimes(OneTimeCode::class, 1);
    }

    public function test_request_allowed_again_after_cooldown(): void
    {
        Notification::fake();

        $this->requestCode()->assertStatus(202);

        $this->travel(61)->seconds();

        $this->requestCode()->assertStatus(202);
    }

    public function test_banned_member_still_receives_code(): void
    {
        Notification::fake();
        User::factory()->banned()->create(['phone' => self::PHONE]);

        $this->requestCode()
            ->assertStatus(202)
            ->assertExactJson(self::SENT);

        Notification::assertSentOnDemandTimes(OneTimeCode::class, 1);
    }

    public function test_sixth_request_in_an_hour_is_throttled(): void
    {
        Notification::fake();

        foreach (range(1, 5) as $ignored) {
            $this->requestCode()->assertStatus(202);
            $this->travel(61)->seconds();
        }

        $this->requestCode()
            ->assertStatus(429)
            ->assertJsonMissingPath('resend_in');
    }

    public function test_invalid_phone_is_still_throttled_per_ip(): void
    {
        config(['otp.requests_per_ip_per_hour' => 2]);

        $this->postJson(route('auth.otp.request'), ['phone' => ['x']])->assertStatus(422);
        $this->postJson(route('auth.otp.request'), ['phone' => ['x']])->assertStatus(422);
        $this->postJson(route('auth.otp.request'), ['phone' => ['x']])->assertStatus(429);
    }
}
