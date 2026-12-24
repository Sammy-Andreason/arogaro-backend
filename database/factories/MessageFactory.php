<?php

namespace Database\Factories;

use App\Enums\MessageType;
use App\Models\Message;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * Define the model's default state: an unread text message from the first member of a new match.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sender_id' => User::factory(),
            'match_id' => fn (array $attributes): int => UserMatch::factory()->create(['user_one_id' => $attributes['sender_id']])->id,
            'type' => MessageType::Text,
            'body' => fake()->sentence(),
        ];
    }

    /**
     * A message in the match from one of its members.
     */
    public function between(UserMatch $match, User $sender): static
    {
        return $this->for($match, 'match')->state(['sender_id' => $sender->id]);
    }

    public function image(): static
    {
        return $this->state(fn (): array => [
            'type' => MessageType::Image,
            'body' => null,
            'media_path' => fn (array $attributes): string => Message::mediaDirectory($attributes['match_id']).'/'.fake()->uuid().'.'.MessageType::Image->extension(),
        ]);
    }

    public function voice(): static
    {
        return $this->state(fn (): array => [
            'type' => MessageType::Voice,
            'body' => null,
            'media_path' => fn (array $attributes): string => Message::mediaDirectory($attributes['match_id']).'/'.fake()->uuid().'.'.MessageType::Voice->extension(),
            'duration' => fake()->numberBetween(1, config('chat.voice_max_seconds')),
        ]);
    }

    public function read(): static
    {
        return $this->state(fn (): array => ['read_at' => now()]);
    }
}
