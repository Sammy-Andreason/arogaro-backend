<?php

namespace App\Models;

use App\Enums\OtpVerification;
use Database\Factories\PhoneOtpFactory;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The single live sign-in code for a phone number. Only a keyed hash of the code is stored.
 */
#[Fillable(['phone', 'code_hash', 'expires_at'])]
#[Hidden(['code_hash'])]
class PhoneOtp extends Model
{
    /** @use HasFactory<PhoneOtpFactory> */
    use DetectsConcurrencyErrors, HasFactory, MassPrunable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public static function hashCode(string $phone, string $code): string
    {
        return hash_hmac('sha256', $phone.'|'.$code, config('app.key'));
    }

    /**
     * Replace the phone's code with a fresh one and return it in plain text, the only time it exists.
     * Returns null when a concurrent request issued a code first (a unique-key clash, or a deadlock or
     * lock timeout, which at top level surface as a plain QueryException); callers treat that as the resend cooldown.
     */
    public static function issue(string $phone): ?string
    {
        $length = config('otp.length');
        $code = Str::padLeft((string) random_int(0, (10 ** $length) - 1), $length, '0');

        try {
            DB::transaction(function () use ($phone, $code): void {
                static::where('phone', $phone)->delete();

                static::create([
                    'phone' => $phone,
                    'code_hash' => static::hashCode($phone, $code),
                    'expires_at' => now()->addMinutes(config('otp.ttl_minutes')),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        } catch (QueryException $e) {
            if ((new static)->causedByConcurrencyError($e)) {
                return null;
            }

            throw $e;
        }

        return $code;
    }

    public static function secondsUntilResend(string $phone): int
    {
        $row = static::where('phone', $phone)->first();

        if ($row === null) {
            return 0;
        }

        return max(0, (int) ceil(config('otp.resend_cooldown_seconds') - $row->created_at->diffInSeconds(now())));
    }

    /**
     * Check a submitted code. Every step is a conditional update, so concurrent guesses cannot exceed
     * the attempt limit and a correct code can be consumed only once.
     */
    public static function attempt(string $phone, string $code): OtpVerification
    {
        $otp = static::where('phone', $phone)->first();

        if ($otp === null || $otp->consumed_at !== null || $otp->expires_at->lte(now())) {
            return OtpVerification::Invalid;
        }

        $maxAttempts = config('otp.max_attempts');

        $incremented = static::whereKey($otp->id)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', $maxAttempts)
            ->increment('attempts');

        if ($incremented === 0) {
            return static::whereKey($otp->id)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->where('attempts', '>=', $maxAttempts)
                ->exists() ? OtpVerification::TooManyAttempts : OtpVerification::Invalid;
        }

        if (! hash_equals($otp->code_hash, static::hashCode($phone, $code))) {
            return $otp->attempts + 1 >= $maxAttempts ? OtpVerification::TooManyAttempts : OtpVerification::Invalid;
        }

        $consumed = static::whereKey($otp->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        return $consumed === 0 ? OtpVerification::Invalid : OtpVerification::Verified;
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now()->subDay());
    }
}
