<?php

namespace Tests\Feature\Models;

use App\Enums\AccountStatus;
use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\PhotoStatus;
use App\Enums\SwipeAction;
use App\Models\Block;
use App\Models\Photo;
use App\Models\Swipe;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SwipeTest extends TestCase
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

    public function test_like_without_reciprocal_creates_no_match(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();

        $result = $viewer->swipeOn($candidate->id, SwipeAction::Like);

        $this->assertTrue($result['created']);
        $this->assertNull($result['match']);
        $this->assertSame(SwipeAction::Like, $result['swipe']->action);
        $this->assertSame($candidate->id, $result['target']->id);
        $this->assertDatabaseCount('swipes', 1);
        $this->assertDatabaseHas('swipes', ['swiper_id' => $viewer->id, 'target_id' => $candidate->id, 'action' => SwipeAction::Like]);
        $this->assertDatabaseCount('matches', 0);
    }

    public function test_mutual_like_creates_one_match(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();

        $first = $viewer->swipeOn($candidate->id, SwipeAction::Like);
        $second = $candidate->swipeOn($viewer->id, SwipeAction::Like);

        $this->assertNull($first['match']);
        $this->assertTrue($second['created']);
        $this->assertInstanceOf(UserMatch::class, $second['match']);
        $this->assertDatabaseCount('matches', 1);
        $this->assertDatabaseHas('matches', [
            'id' => $second['match']->id,
            'user_one_id' => min($viewer->id, $candidate->id),
            'user_two_id' => max($viewer->id, $candidate->id),
        ]);
        $this->assertDatabaseHas('swipes', ['swiper_id' => $viewer->id, 'target_id' => $candidate->id, 'action' => SwipeAction::Like]);
        $this->assertDatabaseHas('swipes', ['swiper_id' => $candidate->id, 'target_id' => $viewer->id, 'action' => SwipeAction::Like]);
    }

    public function test_like_after_pass_creates_no_match(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();
        Swipe::factory()->pass()->create(['swiper_id' => $candidate->id, 'target_id' => $viewer->id]);

        $result = $viewer->swipeOn($candidate->id, SwipeAction::Like);

        $this->assertTrue($result['created']);
        $this->assertNull($result['match']);
        $this->assertDatabaseCount('matches', 0);
    }

    public function test_repeat_swipe_is_idempotent_and_keeps_first_action(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();
        Swipe::factory()->like()->create(['swiper_id' => $candidate->id, 'target_id' => $viewer->id]);

        $first = $viewer->swipeOn($candidate->id, SwipeAction::Pass);
        $repeat = $viewer->swipeOn($candidate->id, SwipeAction::Like);

        $this->assertFalse($repeat['created']);
        $this->assertSame($first['swipe']->id, $repeat['swipe']->id);
        $this->assertSame(SwipeAction::Pass, $repeat['swipe']->action);
        $this->assertSame($candidate->id, $repeat['target']->id);
        $this->assertNull($repeat['match']);
        $this->assertSame(1, $viewer->swipesGiven()->count());
        $this->assertDatabaseCount('matches', 0);
    }

    public function test_repeat_on_matched_pair_returns_the_match(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();
        $viewer->swipeOn($candidate->id, SwipeAction::Like);
        $match = $candidate->swipeOn($viewer->id, SwipeAction::Like)['match'];

        $repeat = $viewer->swipeOn($candidate->id, SwipeAction::Like);

        $this->assertFalse($repeat['created']);
        $this->assertSame($match->id, $repeat['match']?->id);
        $this->assertDatabaseCount('matches', 1);
        $this->assertDatabaseCount('swipes', 2);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hiddenMatchCases(): array
    {
        return collect(['banned', 'suspended', 'viewer blocked candidate', 'candidate blocked viewer'])
            ->mapWithKeys(fn (string $name): array => [$name => [$name]])->all();
    }

    #[DataProvider('hiddenMatchCases')]
    public function test_repeat_on_hidden_match_reports_not_matched(string $case): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();
        $viewer->swipeOn($candidate->id, SwipeAction::Like);
        $candidate->swipeOn($viewer->id, SwipeAction::Like);

        match ($case) {
            'banned' => $candidate->forceFill(['status' => AccountStatus::Banned])->save(),
            'suspended' => $candidate->forceFill(['status' => AccountStatus::Suspended])->save(),
            'viewer blocked candidate' => Block::factory()->create(['blocker_id' => $viewer->id, 'blocked_id' => $candidate->id]),
            'candidate blocked viewer' => Block::factory()->create(['blocker_id' => $candidate->id, 'blocked_id' => $viewer->id]),
        };

        $repeat = $viewer->swipeOn($candidate->id, SwipeAction::Like);

        $this->assertFalse($repeat['created']);
        $this->assertSame(SwipeAction::Like, $repeat['swipe']->action);
        $this->assertNull($repeat['match']);
        $this->assertDatabaseCount('matches', 1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unavailableTargetCases(): array
    {
        return collect([
            'yourself', 'unknown id', 'banned target', 'target blocked the viewer', 'viewer blocked the target',
            'target outside the viewer age range', 'target with only a pending photo',
        ])->mapWithKeys(fn (string $name): array => [$name => [$name]])->all();
    }

    #[DataProvider('unavailableTargetCases')]
    public function test_target_must_be_in_the_deck(string $case): void
    {
        $viewer = $this->viewer();

        $targetId = match ($case) {
            'yourself' => $viewer->id,
            'unknown id' => 999999,
            'banned target' => $this->candidate(['status' => AccountStatus::Banned])->id,
            'target blocked the viewer' => tap($this->candidate(), fn (User $target) => Block::factory()->create(['blocker_id' => $target->id, 'blocked_id' => $viewer->id]))->id,
            'viewer blocked the target' => tap($this->candidate(), fn (User $target) => Block::factory()->create(['blocker_id' => $viewer->id, 'blocked_id' => $target->id]))->id,
            'target outside the viewer age range' => $this->candidate(['birthday' => today()->subYears(40)->subDays(10)])->id,
            'target with only a pending photo' => tap($this->candidate(), fn (User $target) => $target->photos()->update(['status' => PhotoStatus::Pending]))->id,
        };

        try {
            $viewer->swipeOn($targetId, SwipeAction::Like);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            $this->assertSame(["This member isn't available."], $exception->errors()['target_id'] ?? null);
        }

        $this->assertDatabaseCount('swipes', 0);
    }
}
