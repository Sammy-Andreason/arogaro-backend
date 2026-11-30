<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserMatch>
 */
class UserMatchFactory extends Factory
{
    /**
     * Define the model's default state: two new members, lower id first.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        [$first, $second] = User::factory()->count(2)->create()->sortBy('id')->values()->all();

        return [
            'user_one_id' => $first->id,
            'user_two_id' => $second->id,
        ];
    }
}
