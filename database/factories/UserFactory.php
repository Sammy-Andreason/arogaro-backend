<?php

namespace Database\Factories;

use App\Enums\AccountStatus;
use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\Language;
use App\Enums\Purpose;
use App\Enums\Qualification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state: a fully onboarded, active member.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $interestedIn = [
            'interested_in_men' => fake()->boolean(),
            'interested_in_women' => fake()->boolean(),
            'interested_in_nonbinary' => fake()->boolean(20),
        ];

        if (! in_array(true, $interestedIn, true)) {
            $interestedIn['interested_in_women'] = true;
        }

        return [
            'phone' => '+97517'.fake()->unique()->numerify('######'),
            'phone_verified_at' => now(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'birthday' => fake()->dateTimeBetween('-40 years', '-20 years')->format('Y-m-d'),
            'gender' => fake()->randomElement(Gender::cases()),
            ...$interestedIn,
            'home_dzongkhag' => fake()->randomElement(Dzongkhag::cases()),
            'purpose' => fake()->randomElement(Purpose::cases()),
            'qualification' => fake()->randomElement(Qualification::cases()),
            'languages' => fake()->randomElements(Language::cases(), fake()->numberBetween(1, 3)),
            'bio' => fake()->sentence(),
            'onboarded_at' => now(),
        ];
    }

    /**
     * A member who has only entered a phone number and not yet finished onboarding.
     */
    public function unfinished(): static
    {
        return $this->state(fn (array $attributes): array => [
            'first_name' => null,
            'last_name' => null,
            'birthday' => null,
            'gender' => null,
            'interested_in_men' => false,
            'interested_in_women' => false,
            'interested_in_nonbinary' => false,
            'home_dzongkhag' => null,
            'purpose' => null,
            'qualification' => null,
            'languages' => null,
            'bio' => null,
            'onboarded_at' => null,
        ]);
    }

    /**
     * A member who has filled in every field onboarding needs but has no photo yet, so is not onboarded.
     */
    public function readyToOnboard(): static
    {
        return $this->unfinished()
            ->gender(Gender::Woman)
            ->interestedIn(Gender::Man)
            ->livesIn(Dzongkhag::Paro)
            ->state(fn (array $attributes): array => [
                'first_name' => 'Pema',
                'birthday' => now()->subYears(25)->toDateString(),
                'purpose' => Purpose::HereToDate,
            ]);
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes): array => ['verified_at' => now()]);
    }

    public function banned(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => AccountStatus::Banned]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => AccountStatus::Suspended]);
    }

    public function aged(int $years): static
    {
        return $this->state(fn (array $attributes): array => [
            'birthday' => now()->subYears($years)->subDays(fake()->numberBetween(0, 300))->toDateString(),
        ]);
    }

    public function livesIn(Dzongkhag $dzongkhag): static
    {
        return $this->state(fn (array $attributes): array => ['home_dzongkhag' => $dzongkhag]);
    }

    public function gender(Gender $gender): static
    {
        return $this->state(fn (array $attributes): array => ['gender' => $gender]);
    }

    public function interestedIn(Gender ...$genders): static
    {
        return $this->state(fn (array $attributes): array => collect(Gender::cases())
            ->mapWithKeys(fn (Gender $gender): array => [
                $gender->interestColumn() => in_array($gender, $genders, true),
            ])
            ->all());
    }
}
