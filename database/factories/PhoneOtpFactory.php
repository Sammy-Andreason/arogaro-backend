<?php

namespace Database\Factories;

use App\Models\PhoneOtp;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PhoneOtp>
 */
class PhoneOtpFactory extends Factory
{
    /**
     * Define the model's default state: a live code, 123456, for a unique 17-prefixed number.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone' => '+97517'.fake()->unique()->numerify('######'),
            'expires_at' => now()->addMinutes(5),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (PhoneOtp $otp): void {
            if ($otp->code_hash === null) {
                $otp->code_hash = PhoneOtp::hashCode($otp->phone, '123456');
            }
        });
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }

    public function consumed(): static
    {
        return $this->state(fn (): array => ['consumed_at' => now()]);
    }
}
