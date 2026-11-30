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
            'code_hash' => fn (array $attributes): string => PhoneOtp::hashCode($attributes['phone'], '123456'),
            'expires_at' => now()->addMinutes(config('otp.ttl_minutes')),
        ];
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
