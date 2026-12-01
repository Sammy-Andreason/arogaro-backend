<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_token(): void
    {
        $this->getJson(route('me.preferences.show'))->assertUnauthorized();
        $this->putJson(route('me.preferences.update'), [])->assertUnauthorized();
    }

    public function test_new_member_gets_defaults(): void
    {
        $member = User::factory()->unfinished()->create();

        $this->withToken($this->tokenFor($member))
            ->getJson(route('me.preferences.show'))
            ->assertOk()
            ->assertExactJson(['data' => ['age_min' => 18, 'age_max' => 40, 'dzongkhags' => ['thimphu']]]);
    }

    public function test_replaces_preferences(): void
    {
        $member = User::factory()->create();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.preferences.update'), ['age_min' => 25, 'age_max' => 35, 'dzongkhags' => ['paro', 'haa']])
            ->assertOk()
            ->assertExactJson(['data' => ['age_min' => 25, 'age_max' => 35, 'dzongkhags' => ['paro', 'haa']]]);

        $member->refresh();
        $this->assertSame(25, $member->preferred_age_min);
        $this->assertSame(35, $member->preferred_age_max);
        $this->assertSame(['paro', 'haa'], $member->preferred_dzongkhags->pluck('value')->all());
    }

    public function test_equal_min_and_max_is_allowed(): void
    {
        $member = User::factory()->create();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.preferences.update'), ['age_min' => 30, 'age_max' => 30, 'dzongkhags' => ['paro']])
            ->assertOk()
            ->assertJsonPath('data.age_min', 30)
            ->assertJsonPath('data.age_max', 30);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPreferences(): array
    {
        $valid = ['age_min' => 25, 'age_max' => 35, 'dzongkhags' => ['paro']];

        return [
            'age_min below the minimum age' => [[...$valid, 'age_min' => 17], 'age_min'],
            'age_max below age_min' => [[...$valid, 'age_max' => 24], 'age_max'],
            'age_max above the maximum age' => [[...$valid, 'age_max' => 101], 'age_max'],
            'no dzongkhags' => [[...$valid, 'dzongkhags' => []], 'dzongkhags'],
            'duplicate dzongkhag' => [[...$valid, 'dzongkhags' => ['paro', 'paro']], 'dzongkhags.0'],
            'unknown dzongkhag' => [[...$valid, 'dzongkhags' => ['delhi']], 'dzongkhags.0'],
            'missing age_min' => [['age_max' => 35, 'dzongkhags' => ['paro']], 'age_min'],
            'non-numeric age_min' => [[...$valid, 'age_min' => 'twenty'], 'age_min'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function test_messages_are_written_for_members(): void
    {
        $member = User::factory()->create();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.preferences.update'), ['age_min' => 30, 'age_max' => 25, 'dzongkhags' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'age_max' => "The oldest age can't be lower than the youngest.",
                'dzongkhags' => 'Choose at least one dzongkhag.',
            ]);
    }

    #[DataProvider('invalidPreferences')]
    public function test_rejects_invalid_preferences(array $payload, string $errorKey): void
    {
        $member = User::factory()->create();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.preferences.update'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey]);
    }

    public function test_rejected_update_changes_nothing(): void
    {
        $member = User::factory()->create();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.preferences.update'), ['age_min' => 17, 'age_max' => 35, 'dzongkhags' => ['paro']])
            ->assertUnprocessable();

        $member->refresh();
        $this->assertSame(18, $member->preferred_age_min);
        $this->assertSame(40, $member->preferred_age_max);
        $this->assertSame(['thimphu'], $member->preferred_dzongkhags->pluck('value')->all());
    }
}
