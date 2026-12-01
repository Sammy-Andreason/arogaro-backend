<?php

namespace Tests\Feature\Api;

use App\Enums\AccountStatus;
use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Models\Block;
use App\Models\Photo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SwipesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A woman looking for men, who appears in every {@see candidate()}'s deck.
     *
     * @param  array<string, mixed>  $state
     */
    private function viewer(array $state = []): User
    {
        return $this->member(Gender::Woman, Gender::Man, $state);
    }

    /**
     * A man looking for women, who passes every one of the {@see viewer()}'s filters unless the state says otherwise.
     *
     * @param  array<string, mixed>  $state
     */
    private function candidate(array $state = []): User
    {
        return $this->member(Gender::Man, Gender::Woman, $state);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function member(Gender $gender, Gender $interestedIn, array $state): User
    {
        $member = User::factory()
            ->gender($gender)
            ->interestedIn($interestedIn)
            ->aged(30)
            ->livesIn(Dzongkhag::Thimphu)
            ->create([
                'preferred_age_min' => 25,
                'preferred_age_max' => 35,
                'preferred_dzongkhags' => [Dzongkhag::Thimphu],
                ...$state,
            ]);

        Photo::factory()->approved()->for($member)->create();

        return $member;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function swipe(User $member, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($member))->postJson(route('swipes.store'), $payload);
    }

    public function test_cannot_swipe_on_blocked_member_in_either_direction(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();
        $this->assertTrue(User::query()->inDeckOf($viewer)->whereKey($candidate->id)->exists());

        $viewer->block($candidate->id);

        $this->swipe($viewer, ['target_id' => $candidate->id, 'action' => 'like'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['target_id' => "This member isn't available."]);
        $this->swipe($candidate, ['target_id' => $viewer->id, 'action' => 'like'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['target_id' => "This member isn't available."]);
        $this->assertDatabaseCount('swipes', 0);
    }

    public function test_requires_token(): void
    {
        $this->postJson(route('swipes.store'), ['target_id' => 1, 'action' => 'like'])->assertUnauthorized();
    }

    public function test_unfinished_member_gets_409(): void
    {
        $member = User::factory()->unfinished()->create();

        $this->swipe($member, ['target_id' => 1, 'action' => 'like'])
            ->assertConflict()
            ->assertExactJson(['message' => 'Finish your profile first.']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_validates_input(array $payload, string $field): void
    {
        $this->swipe($this->viewer(), $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing target' => [['action' => 'like'], 'target_id'],
            'non-numeric target' => [['target_id' => 'abc', 'action' => 'like'], 'target_id'],
            'unknown action' => [['target_id' => 1, 'action' => 'superlike'], 'action'],
            'missing action' => [['target_id' => 1], 'action'],
        ];
    }

    public function test_like_returns_201_not_matched(): void
    {
        $candidate = $this->candidate();

        $this->swipe($this->viewer(), ['target_id' => $candidate->id, 'action' => 'like'])
            ->assertCreated()
            ->assertExactJson(['data' => ['target_id' => $candidate->id, 'action' => 'like', 'matched' => false, 'match' => null]]);
    }

    public function test_second_like_returns_the_match_card(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();

        $this->swipe($candidate, ['target_id' => $viewer->id, 'action' => 'like'])->assertCreated();

        $response = $this->swipe($viewer, ['target_id' => $candidate->id, 'action' => 'like'])
            ->assertCreated()
            ->assertJsonPath('data.matched', true)
            ->assertJsonPath('data.match.member.id', $candidate->id)
            ->assertJsonCount(1, 'data.match.member.photos')
            ->assertJsonMissingPath('data.match.member.match')
            ->assertJsonMissingPath('data.match.member.phone');

        $matchedAt = $response->json('data.match.matched_at');
        $this->assertSame($matchedAt, CarbonImmutable::parse($matchedAt)->toIso8601String());
    }

    public function test_repeat_swipe_returns_200_with_stored_action(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();

        $this->swipe($viewer, ['target_id' => $candidate->id, 'action' => 'pass'])->assertCreated();

        $this->swipe($viewer, ['target_id' => $candidate->id, 'action' => 'like'])
            ->assertOk()
            ->assertJsonPath('data.action', 'pass')
            ->assertJsonPath('data.matched', false);

        $this->assertDatabaseCount('swipes', 1);
    }

    public function test_repeat_after_block_hides_the_match(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();

        $this->swipe($candidate, ['target_id' => $viewer->id, 'action' => 'like']);
        $this->swipe($viewer, ['target_id' => $candidate->id, 'action' => 'like'])->assertJsonPath('data.matched', true);
        Block::factory()->create(['blocker_id' => $candidate->id, 'blocked_id' => $viewer->id]);

        $this->swipe($viewer, ['target_id' => $candidate->id, 'action' => 'like'])
            ->assertOk()
            ->assertJsonPath('data.action', 'like')
            ->assertJsonPath('data.matched', false)
            ->assertJsonPath('data.match', null);
    }

    public function test_unavailable_target_is_422(): void
    {
        $candidate = $this->candidate(['status' => AccountStatus::Banned]);

        $this->swipe($this->viewer(), ['target_id' => $candidate->id, 'action' => 'like'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['target_id' => "This member isn't available."]);

        $this->assertDatabaseCount('swipes', 0);
    }
}
