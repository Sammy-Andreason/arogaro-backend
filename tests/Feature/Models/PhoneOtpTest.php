<?php

namespace Tests\Feature\Models;

use App\Enums\OtpVerification;
use App\Models\PhoneOtp;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

        do {
            $new = PhoneOtp::issue(self::PHONE);
        } while ($new === $old);

        $this->assertSame(1, PhoneOtp::count());
        $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt(self::PHONE, $old));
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

        $this->travel(config('otp.ttl_minutes') * 60 + 1)->seconds();

        $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt(self::PHONE, $code));
    }

    public function test_code_is_still_valid_just_before_expiry(): void
    {
        $this->freezeSecond();

        $code = PhoneOtp::issue(self::PHONE);

        $this->travel(config('otp.ttl_minutes') * 60 - 1)->seconds();

        $this->assertSame(OtpVerification::Verified, PhoneOtp::attempt(self::PHONE, $code));
    }

    public function test_consumed_and_expired_rows_are_invalid(): void
    {
        $consumed = PhoneOtp::factory()->consumed()->create();
        $expired = PhoneOtp::factory()->expired()->create();

        $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt($consumed->phone, '123456'));
        $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt($expired->phone, '123456'));
    }

    public function test_code_is_refused_after_max_attempts_even_when_correct(): void
    {
        $code = PhoneOtp::issue(self::PHONE);
        $wrong = Str::padLeft((string) ((((int) $code) + 1) % 1000000), 6, '0');

        for ($i = 1; $i < config('otp.max_attempts'); $i++) {
            $this->assertSame(OtpVerification::Invalid, PhoneOtp::attempt(self::PHONE, $wrong));
        }

        $this->assertSame(OtpVerification::TooManyAttempts, PhoneOtp::attempt(self::PHONE, $wrong));

        $this->assertSame(OtpVerification::TooManyAttempts, PhoneOtp::attempt(self::PHONE, $code));
    }

    public function test_concurrency_error_while_issuing_is_treated_as_cooldown(): void
    {
        // RefreshDatabase wraps the test in a transaction, which would turn the error into a DeadlockException.
        // Production issues the code at top level, so leave the wrapper for the duration of the call.
        DB::rollBack();

        PhoneOtp::creating(function (): void {
            throw new QueryException('testing', 'insert into phone_otps', [], new Exception('Deadlock found when trying to get lock; try restarting transaction'));
        });

        try {
            $this->assertNull(PhoneOtp::issue(self::PHONE));
        } finally {
            DB::beginTransaction();
        }
    }

    public function test_other_query_errors_while_issuing_are_rethrown(): void
    {
        PhoneOtp::creating(function (): void {
            throw new QueryException('testing', 'insert into phone_otps', [], new Exception('disk I/O error'));
        });

        $this->expectException(QueryException::class);

        PhoneOtp::issue(self::PHONE);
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
}
