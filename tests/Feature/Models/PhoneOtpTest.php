<?php

namespace Tests\Feature\Models;

use App\Enums\OtpVerification;
use App\Models\PhoneOtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneOtpTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+97517123456';

    public function test_issue_returns_six_digit_code_and_stores_only_its_hash(): void
    {
        $code = PhoneOtp::issue(self::PHONE);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $stored = PhoneOtp::where('phone', self::PHONE)->value('code_hash');
        $this->assertNotSame($code, $stored);
        $this->assertStringNotContainsString($code, $stored);
        $this->assertSame(PhoneOtp::hashCode(self::PHONE, $code), $stored);
    }

    public function test_issue_replaces_previous_code_for_the_phone(): void
    {
        $old = PhoneOtp::issue(self::PHONE);
        $new = PhoneOtp::issue(self::PHONE);

        $this->assertSame(1, PhoneOtp::count());
        $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt(self::PHONE, $this->differentFrom($new, $old)));
        $this->assertSame(OtpVerification::Verified, PhoneOtp::attempt(self::PHONE, $new));
    }

    public function test_correct_code_verifies_once(): void
    {
        $code = PhoneOtp::issue(self::PHONE);

        $this->assertSame(OtpVerification::Verified, PhoneOtp::attempt(self::PHONE, $code));
        $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt(self::PHONE, $code));
    }

    public function test_expired_code_is_invalid(): void
    {
        $code = PhoneOtp::issue(self::PHONE);

        $this->travel(5)->minutes();
        $this->travel(1)->seconds();

        $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt(self::PHONE, $code));
    }

    public function test_code_is_refused_after_max_attempts_even_when_correct(): void
    {
        $code = PhoneOtp::issue(self::PHONE);
        $wrong = $this->differentFrom($code);

        for ($i = 0; $i < config('otp.max_attempts'); $i++) {
            $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt(self::PHONE, $wrong));
        }

        $this->assertSame(OtpVerification::TooManyAttempts, PhoneOtp::attempt(self::PHONE, $code));
    }

    public function test_code_for_another_phone_is_invalid(): void
    {
        $code = PhoneOtp::issue(self::PHONE);

        $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt('+97517999999', $code));
        $this->assertSame(OtpVerification::Verified, PhoneOtp::attempt(self::PHONE, $code));
    }

    public function test_seconds_until_resend_counts_down_cooldown(): void
    {
        $this->freezeSecond();

        $this->assertSame(0, PhoneOtp::secondsUntilResend(self::PHONE));

        PhoneOtp::issue(self::PHONE);
        $this->assertSame(60, PhoneOtp::secondsUntilResend(self::PHONE));

        $this->travel(59)->seconds();
        $this->assertSame(1, PhoneOtp::secondsUntilResend(self::PHONE));

        $this->travel(1)->seconds();
        $this->assertSame(0, PhoneOtp::secondsUntilResend(self::PHONE));
    }

    public function test_prunes_codes_expired_over_a_day_ago(): void
    {
        $old = PhoneOtp::factory()->create(['expires_at' => now()->subDays(2)]);
        $recent = PhoneOtp::factory()->create(['expires_at' => now()->subHour()]);

        $this->artisan('model:prune', ['--model' => [PhoneOtp::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    private function differentFrom(string ...$codes): string
    {
        do {
            $candidate = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (in_array($candidate, $codes, true));

        return $candidate;
    }
}
