<?php

namespace Tests\Feature\Api;

use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\Language;
use App\Enums\Purpose;
use App\Enums\Qualification;
use App\Http\Resources\MemberCardResource;
use App\Models\Block;
use App\Models\Interest;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\Swipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DiscoverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
    }

    /**
     * A 30-year-old woman in Thimphu looking for men aged 25 to 35 in Thimphu or Paro, with every scoring input pinned.
     *
     * @param  array<string, mixed>  $state
     */
    private function viewer(array $state = []): User
    {
        return User::factory()
            ->gender(Gender::Woman)
            ->interestedIn(Gender::Man)
            ->create([
                'birthday' => today()->subYears(30)->subDays(100),
                'home_dzongkhag' => Dzongkhag::Thimphu,
                'preferred_age_min' => 25,
                'preferred_age_max' => 35,
                'preferred_dzongkhags' => [Dzongkhag::Thimphu, Dzongkhag::Paro],
                'purpose' => Purpose::HereToDate,
                'qualification' => Qualification::Degree,
                'languages' => [Language::English],
                'verified_at' => null,
                'last_active_at' => null,
                ...$state,
            ]);
    }

    /**
     * A candidate who passes every deck filter, with one approved photo and every scoring input pinned.
     *
     * @param  array<string, mixed>  $state
     * @param  list<Interest>  $interests
     */
    private function candidate(array $state = [], array $interests = []): User
    {
        $candidate = User::factory()
            ->gender(Gender::Man)
            ->interestedIn(Gender::Woman)
            ->create([
                'birthday' => today()->subYears(30)->subDays(100),
                'home_dzongkhag' => Dzongkhag::Thimphu,
                'preferred_age_min' => 25,
                'preferred_age_max' => 35,
                'purpose' => Purpose::HereToDate,
                'qualification' => Qualification::Degree,
                'languages' => [Language::English],
                'verified_at' => null,
                'last_active_at' => null,
                ...$state,
            ]);

        $candidate->interests()->attach(array_map(fn (Interest $interest): int => $interest->id, $interests));
        Photo::factory()->approved()->for($candidate)->create();

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function discover(User $viewer, array $query = []): TestResponse
    {
        return $this->withToken($this->tokenFor($viewer))->getJson(route('discover', $query));
    }

    public function test_requires_token(): void
    {
        $this->getJson(route('discover'))->assertUnauthorized();
    }

    public function test_unfinished_viewer_gets_409(): void
    {
        $viewer = User::factory()->unfinished()->create();

        $this->discover($viewer)
            ->assertConflict()
            ->assertExactJson(['message' => 'Finish your profile to see matches.']);
    }

    public function test_unfinished_viewer_gets_409_before_validation(): void
    {
        $viewer = User::factory()->unfinished()->create();

        $this->discover($viewer, ['per_page' => 99])
            ->assertConflict()
            ->assertExactJson(['message' => 'Finish your profile to see matches.']);
    }

    public function test_card_omits_match_and_photos_when_not_prepared(): void
    {
        $card = (new MemberCardResource(User::factory()->create()))->resolve(request());

        $this->assertArrayNotHasKey('match', $card);
        $this->assertArrayNotHasKey('photos', $card);
    }

    public function test_equal_scores_keep_recency_order(): void
    {
        config(['matching.boosts.recently_active' => 0]);
        $viewer = $this->viewer();
        $never = $this->candidate();
        $twoDays = $this->candidate(['last_active_at' => now()->subDays(2)]);
        $oneDay = $this->candidate(['last_active_at' => now()->subDay()]);

        $response = $this->discover($viewer)->assertOk();

        $this->assertCount(1, array_unique($response->json('data.*.match')));
        $this->assertSame([$oneDay->id, $twoDays->id, $never->id], $response->json('data.*.id'));
    }

    public function test_returns_ranked_cards(): void
    {
        [$music, $hiking] = Interest::factory()->count(2)->create();
        $viewer = $this->viewer();
        $viewer->interests()->attach([$music->id, $hiking->id]);

        $worst = $this->candidate([
            'home_dzongkhag' => Dzongkhag::Paro,
            'purpose' => Purpose::ReadyForRelationship,
            'languages' => [Language::Dzongkha],
        ]);
        $middle = $this->candidate(['languages' => [Language::Dzongkha]]);
        $best = $this->candidate([], [$music, $hiking]);

        $response = $this->discover($viewer)->assertOk();

        $this->assertSame([$best->id, $middle->id, $worst->id], $response->json('data.*.id'));
        [$bestMatch, $middleMatch, $worstMatch] = $response->json('data.*.match');
        $this->assertGreaterThan($middleMatch, $bestMatch);
        $this->assertGreaterThan($worstMatch, $middleMatch);
    }

    public function test_staff_weight_change_reorders_the_deck(): void
    {
        $music = Interest::factory()->create();
        $viewer = $this->viewer();
        $viewer->interests()->attach($music->id);

        $sharesInterests = $this->candidate([
            'home_dzongkhag' => Dzongkhag::Paro,
            'purpose' => Purpose::ReadyForRelationship,
            'languages' => [Language::Dzongkha],
        ], [$music]);
        $sharesPurpose = $this->candidate([
            'home_dzongkhag' => Dzongkhag::Paro,
            'languages' => [Language::Dzongkha],
        ]);

        $this->assertSame([$sharesPurpose->id, $sharesInterests->id], $this->discover($viewer)->json('data.*.id'));

        Setting::writeMatchWeights(['purpose' => 0, 'interests' => 55]);

        $this->assertSame([$sharesInterests->id, $sharesPurpose->id], $this->discover($viewer)->json('data.*.id'));
    }

    public function test_card_is_public_and_shows_only_approved_photos(): void
    {
        $archery = Interest::factory()->create(['name' => 'Archery']);
        $viewer = $this->viewer();
        $candidate = $this->candidate([
            'first_name' => 'Karma',
            'middle_name' => 'Dorji',
            'last_name' => 'Wangchuk',
            'bio' => 'Weekend archer.',
            'languages' => [Language::English, Language::Dzongkha],
        ], [$archery]);
        $candidate->photos()->delete();
        Photo::factory()->for($candidate)->create(['position' => 1]);
        $approved = Photo::factory()->approved()->for($candidate)->create(['position' => 2]);
        Photo::factory()->rejected()->for($candidate)->create(['position' => 3]);

        $response = $this->discover($viewer)->assertOk()->assertJsonCount(1, 'data');
        $card = $response->json('data.0');

        $this->assertSame([
            'id', 'first_name', 'age', 'zodiac_sign', 'gender', 'home_dzongkhag', 'purpose', 'qualification',
            'languages', 'bio', 'verified', 'interests', 'photos', 'match',
        ], array_keys($card));
        $this->assertSame($candidate->id, $card['id']);
        $this->assertSame('Karma', $card['first_name']);
        $this->assertSame(30, $card['age']);
        $this->assertSame('man', $card['gender']);
        $this->assertSame('thimphu', $card['home_dzongkhag']);
        $this->assertSame('Weekend archer.', $card['bio']);
        $this->assertSame(['english', 'dzongkha'], $card['languages']);
        $this->assertFalse($card['verified']);
        $this->assertSame('Archery', $card['interests'][0]['name']);
        $this->assertSame([['id' => $approved->id, 'url' => $approved->url, 'position' => 1]], $card['photos']);
        $this->assertIsInt($card['match']);

        $json = $response->getContent();
        foreach (['phone', 'last_name', 'middle_name', 'birthday', 'status', 'rejection_reason', 'preferred_', 'Wangchuk', 'Dorji'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $json);
        }
    }

    public function test_paginates(): void
    {
        $viewer = $this->viewer();
        $candidates = collect(range(1, 5))->map(fn (): User => $this->candidate());

        $first = $this->discover($viewer, ['per_page' => 2])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3);
        $second = $this->discover($viewer, ['per_page' => 2, 'page' => 2])->assertJsonCount(2, 'data');
        $third = $this->discover($viewer, ['per_page' => 2, 'page' => 3])->assertJsonCount(1, 'data');

        $ids = [...$first->json('data.*.id'), ...$second->json('data.*.id'), ...$third->json('data.*.id')];
        $this->assertCount(5, array_unique($ids));
        $this->assertEqualsCanonicalizing($candidates->pluck('id')->all(), $ids);
    }

    public function test_per_page_is_validated(): void
    {
        $viewer = $this->viewer();

        $this->discover($viewer, ['per_page' => 51])->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->discover($viewer, ['per_page' => 0])->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_swiped_and_blocked_candidates_are_absent(): void
    {
        $viewer = $this->viewer();
        $swiped = $this->candidate();
        $blocked = $this->candidate();
        $shown = $this->candidate();
        Swipe::factory()->like()->create(['swiper_id' => $viewer->id, 'target_id' => $swiped->id]);
        Block::factory()->create(['blocker_id' => $blocked->id, 'blocked_id' => $viewer->id]);

        $this->discover($viewer)->assertOk()->assertJsonPath('data.*.id', [$shown->id]);
    }

    public function test_pool_is_capped_to_most_recently_active(): void
    {
        config(['matching.candidate_pool' => 2]);
        $viewer = $this->viewer();
        $stale = $this->candidate(['last_active_at' => now()->subDays(10)]);
        $recent = $this->candidate(['last_active_at' => now()->subDays(1)]);
        $lessRecent = $this->candidate(['last_active_at' => now()->subDays(2)]);

        $response = $this->discover($viewer)->assertOk()->assertJsonPath('meta.total', 2);

        $this->assertEqualsCanonicalizing([$recent->id, $lessRecent->id], $response->json('data.*.id'));
        $this->assertNotContains($stale->id, $response->json('data.*.id'));
    }

    public function test_query_count_does_not_grow_with_candidate_count(): void
    {
        $music = Interest::factory()->create();
        $viewer = $this->viewer();
        $viewer->interests()->attach($music->id);
        $addCandidates = fn (int $count) => collect(range(1, $count))->each(fn () => $this->candidate([], [$music]));

        $addCandidates(3);
        $this->discover($viewer)->assertOk();

        $countQueries = function () use ($viewer): int {
            $queries = 0;
            DB::listen(function () use (&$queries): void {
                $queries++;
            });
            $this->discover($viewer)->assertOk();

            return $queries;
        };

        $withThree = $countQueries();
        $addCandidates(7);
        $withTen = $countQueries();

        $this->assertSame($withThree, $withTen);
    }
}
