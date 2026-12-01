<?php

namespace Tests\Feature\Models;

use App\Enums\AccountStatus;
use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\PhotoStatus;
use App\Models\Block;
use App\Models\Photo;
use App\Models\Swipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeckFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_deck_requires_an_onboarded_viewer(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The deck needs an onboarded viewer.');

        User::query()->inDeckOf(User::factory()->unfinished()->create())->get();
    }

    private function viewer(): User
    {
        return User::factory()
            ->gender(Gender::Woman)
            ->interestedIn(Gender::Man)
            ->aged(30)
            ->livesIn(Dzongkhag::Thimphu)
            ->create([
                'preferred_age_min' => 25,
                'preferred_age_max' => 35,
                'preferred_dzongkhags' => [Dzongkhag::Thimphu],
            ]);
    }

    /**
     * A candidate who passes every filter unless the state says otherwise.
     *
     * @param  array<string, mixed>  $state
     */
    private function candidate(array $state = []): User
    {
        $candidate = User::factory()
            ->gender(Gender::Man)
            ->interestedIn(Gender::Woman)
            ->aged(30)
            ->livesIn(Dzongkhag::Thimphu)
            ->create([
                'preferred_age_min' => 25,
                'preferred_age_max' => 35,
                'preferred_dzongkhags' => [Dzongkhag::Thimphu],
                ...$state,
            ]);

        Photo::factory()->approved()->for($candidate)->create();

        return $candidate;
    }

    /**
     * @return list<int>
     */
    private function deckIds(User $viewer): array
    {
        return User::inDeckOf($viewer)->pluck('id')->all();
    }

    public function test_includes_candidate_passing_every_filter(): void
    {
        $viewer = $this->viewer();
        $candidate = $this->candidate();

        $this->assertSame([$candidate->id], $this->deckIds($viewer));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function failingCases(): array
    {
        return collect([
            'wrong gender', 'not interested in viewer gender', 'candidate too young', 'candidate too old',
            'viewer too old for candidate', 'viewer too young for candidate', 'dzongkhag not selected',
            'liked already', 'passed already', 'viewer blocked candidate', 'candidate blocked viewer',
            'banned', 'suspended', 'unfinished', 'only pending photo', 'only rejected photo', 'no photo',
        ])->mapWithKeys(fn (string $name): array => [$name => [$name]])->all();
    }

    #[DataProvider('failingCases')]
    public function test_excludes_candidate_failing_one_filter(string $case): void
    {
        $viewer = $this->viewer();

        $candidate = match ($case) {
            'wrong gender' => $this->candidate(['gender' => Gender::Woman]),
            'not interested in viewer gender' => $this->candidate(['interested_in_women' => false, 'interested_in_men' => true]),
            'candidate too young' => $this->candidate(['birthday' => today()->subYears(24)->subDays(10)]),
            'candidate too old' => $this->candidate(['birthday' => today()->subYears(36)->subDays(10)]),
            'viewer too old for candidate' => $this->candidate(['preferred_age_min' => 18, 'preferred_age_max' => 29]),
            'viewer too young for candidate' => $this->candidate(['preferred_age_min' => 31, 'preferred_age_max' => 35]),
            'dzongkhag not selected' => $this->candidate(['home_dzongkhag' => Dzongkhag::Paro]),
            'liked already' => tap($this->candidate(), fn (User $candidate) => Swipe::factory()->like()->create(['swiper_id' => $viewer->id, 'target_id' => $candidate->id])),
            'passed already' => tap($this->candidate(), fn (User $candidate) => Swipe::factory()->pass()->create(['swiper_id' => $viewer->id, 'target_id' => $candidate->id])),
            'viewer blocked candidate' => tap($this->candidate(), fn (User $candidate) => Block::factory()->create(['blocker_id' => $viewer->id, 'blocked_id' => $candidate->id])),
            'candidate blocked viewer' => tap($this->candidate(), fn (User $candidate) => Block::factory()->create(['blocker_id' => $candidate->id, 'blocked_id' => $viewer->id])),
            'banned' => tap($this->candidate(), fn (User $candidate) => $candidate->forceFill(['status' => AccountStatus::Banned])->save()),
            'suspended' => tap($this->candidate(), fn (User $candidate) => $candidate->forceFill(['status' => AccountStatus::Suspended])->save()),
            'unfinished' => tap($this->candidate(), fn (User $candidate) => $candidate->forceFill(['onboarded_at' => null])->save()),
            'only pending photo' => tap($this->candidate(), fn (User $candidate) => $candidate->photos()->update(['status' => PhotoStatus::Pending])),
            'only rejected photo' => tap($this->candidate(), fn (User $candidate) => $candidate->photos()->update(['status' => PhotoStatus::Rejected])),
            'no photo' => tap($this->candidate(), fn (User $candidate) => $candidate->photos()->delete()),
        };

        $this->assertNotContains($candidate->id, $this->deckIds($viewer));
    }

    public function test_excludes_the_viewer_themself(): void
    {
        $viewer = $this->viewer();
        $viewer->setInterestedInGenders([Gender::Man, Gender::Woman])->save();
        Photo::factory()->approved()->for($viewer)->create();

        $this->assertNotContains($viewer->id, $this->deckIds($viewer));
    }

    public function test_candidate_who_swiped_on_viewer_still_appears(): void
    {
        $viewer = $this->viewer();
        $liker = $this->candidate();
        $passer = $this->candidate();
        Swipe::factory()->like()->create(['swiper_id' => $liker->id, 'target_id' => $viewer->id]);
        Swipe::factory()->pass()->create(['swiper_id' => $passer->id, 'target_id' => $viewer->id]);

        $this->assertEqualsCanonicalizing([$liker->id, $passer->id], $this->deckIds($viewer));
    }

    public function test_age_range_is_inclusive_in_whole_years(): void
    {
        $this->freezeSecond();
        $viewer = $this->viewer();

        $turns25Today = $this->candidate(['birthday' => today()->subYears(25)]);
        $stillThirtyFive = $this->candidate(['birthday' => today()->subYears(36)->addDay()]);
        $still24 = $this->candidate(['birthday' => today()->subYears(25)->addDay()]);
        $turns36Today = $this->candidate(['birthday' => today()->subYears(36)]);

        $ids = $this->deckIds($viewer);

        $this->assertContains($turns25Today->id, $ids);
        $this->assertContains($stillThirtyFive->id, $ids);
        $this->assertNotContains($still24->id, $ids);
        $this->assertNotContains($turns36Today->id, $ids);
    }

    public function test_multiple_dzongkhags_and_genders(): void
    {
        $viewer = $this->viewer();
        $viewer->setInterestedInGenders([Gender::Man, Gender::Nonbinary])->forceFill([
            'preferred_dzongkhags' => [Dzongkhag::Thimphu, Dzongkhag::Paro],
        ])->save();

        $candidate = $this->candidate([
            'gender' => Gender::Nonbinary,
            'home_dzongkhag' => Dzongkhag::Paro,
        ]);

        $this->assertSame([$candidate->id], $this->deckIds($viewer));
    }
}
