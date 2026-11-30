<?php

namespace Database\Factories;

use App\Enums\SwipeAction;
use App\Models\Swipe;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Swipe>
 */
class SwipeFactory extends Factory
{
    /**
     * Define the model's default state: a like between two new members.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'swiper_id' => User::factory(),
            'target_id' => User::factory(),
            'action' => SwipeAction::Like,
        ];
    }

    public function like(): static
    {
        return $this->state(fn (): array => ['action' => SwipeAction::Like]);
    }

    public function pass(): static
    {
        return $this->state(fn (): array => ['action' => SwipeAction::Pass]);
    }
}
