<?php

namespace Database\Factories;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /**
     * Define the model's default state: a pending photo for a new member.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'path' => 'https://picsum.photos/seed/'.fake()->uuid().'/600/800',
            'position' => 1,
            'status' => PhotoStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['status' => PhotoStatus::Approved]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => [
            'status' => PhotoStatus::Rejected,
            'rejection_reason' => fake()->sentence(),
        ]);
    }
}
