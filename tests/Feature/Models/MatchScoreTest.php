<?php

namespace Tests\Feature\Models;

use App\Enums\Dzongkhag;
use App\Enums\Language;
use App\Enums\Purpose;
use App\Enums\Qualification;
use App\Models\Interest;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MatchScoreTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Pin every scoring input so factory randomness cannot leak into a score.
     *
     * @param  array<string, mixed>  $state
     */
    private function member(int $age = 30, array $state = []): User
    {
        return User::factory()->aged($age)->create([
            'purpose' => Purpose::HereToDate,
            'qualification' => Qualification::Degree,
            'languages' => [Language::English],
            'home_dzongkhag' => Dzongkhag::Thimphu,
            'preferred_age_min' => 20,
            'preferred_age_max' => 40,
            'verified_at' => null,
            'last_active_at' => null,
            ...$state,
        ]);
    }

    /**
     * Weights that give one signal everything and the rest nothing.
     *
     * @return array<string, int>
     */
    private function only(string $signal, int $points = 100): array
    {
        return [...array_fill_keys(array_keys(config('matching.weights')), 0), $signal => $points];
    }

    private function withoutBoosts(): void
    {
        config(['matching.boosts.recently_active' => 0, 'matching.boosts.verified' => 0]);
    }

    /**
     * @param  list<Interest>  $interests
     */
    private function withInterests(User $user, array $interests): User
    {
        $user->interests()->sync(array_map(fn (Interest $interest): int => $interest->id, $interests));

        return $user->load('interests');
    }

    /**
     * @return array<string, array{Purpose, Purpose, int}>
     */
    public static function purposePairs(): array
    {
        return [
            'same purpose' => [Purpose::HereToDate, Purpose::HereToDate, 100],
            'here to date vs open to chat' => [Purpose::HereToDate, Purpose::OpenToChat, 50],
            'open to chat vs ready for relationship' => [Purpose::OpenToChat, Purpose::ReadyForRelationship, 50],
            'here to date vs ready for relationship' => [Purpose::HereToDate, Purpose::ReadyForRelationship, 0],
        ];
    }

    #[DataProvider('purposePairs')]
    public function test_purpose_scores(Purpose $viewerPurpose, Purpose $candidatePurpose, int $expected): void
    {
        $this->withoutBoosts();
        $viewer = $this->member(30, ['purpose' => $viewerPurpose]);
        $candidate = $this->member(30, ['purpose' => $candidatePurpose]);

        $this->assertSame($expected, $viewer->matchScoreFor($candidate, $this->only('purpose')));
    }

    public function test_interests_score_is_jaccard_overlap(): void
    {
        $this->withoutBoosts();
        [$a, $b, $c, $d] = Interest::factory()->count(4)->create()->all();
        $weights = $this->only('interests');

        $viewer = $this->withInterests($this->member(), [$a, $b, $c]);
        $candidate = $this->withInterests($this->member(), [$b, $c, $d]);
        $this->assertSame(50, $viewer->matchScoreFor($candidate, $weights));

        $twin = $this->withInterests($this->member(), [$a, $b, $c]);
        $this->assertSame(100, $viewer->matchScoreFor($twin, $weights));

        $nobody = $this->member()->load('interests');
        $alsoNobody = $this->member()->load('interests');
        $this->assertSame(0, $nobody->matchScoreFor($alsoNobody, $weights));
    }

    public function test_language_scores(): void
    {
        $this->withoutBoosts();
        $weights = $this->only('language');
        $viewer = $this->member(30, ['languages' => [Language::English, Language::Dzongkha]]);

        $shared = $this->member(30, ['languages' => [Language::Dzongkha, Language::Nepali]]);
        $this->assertSame(100, $viewer->matchScoreFor($shared, $weights));

        $none = $this->member(30, ['languages' => [Language::Nepali]]);
        $this->assertSame(0, $viewer->matchScoreFor($none, $weights));

        $missing = $this->member(30, ['languages' => null]);
        $this->assertSame(0, $viewer->matchScoreFor($missing, $weights));
    }

    public function test_dzongkhag_scores(): void
    {
        $this->withoutBoosts();
        $weights = $this->only('dzongkhag');
        $viewer = $this->member(30, ['home_dzongkhag' => Dzongkhag::Thimphu]);

        $same = $this->member(30, ['home_dzongkhag' => Dzongkhag::Thimphu]);
        $other = $this->member(30, ['home_dzongkhag' => Dzongkhag::Paro]);

        $this->assertSame(100, $viewer->matchScoreFor($same, $weights));
        $this->assertSame(0, $viewer->matchScoreFor($other, $weights));
    }

    public function test_age_fit_tapers_from_middle_to_edges(): void
    {
        $this->withoutBoosts();
        $weights = $this->only('age');
        $viewer = $this->member(30, ['preferred_age_min' => 20, 'preferred_age_max' => 40]);

        $this->assertSame(100, $viewer->matchScoreFor($this->member(30), $weights));
        $this->assertSame(50, $viewer->matchScoreFor($this->member(20), $weights));
        $this->assertSame(50, $viewer->matchScoreFor($this->member(40), $weights));
        $this->assertSame(75, $viewer->matchScoreFor($this->member(25), $weights));

        $exact = $this->member(30, ['preferred_age_min' => 30, 'preferred_age_max' => 30]);
        $this->assertSame(100, $exact->matchScoreFor($this->member(30), $weights));
    }

    public function test_age_fit_never_goes_below_zero_outside_the_range(): void
    {
        $this->withoutBoosts();
        $viewer = $this->member(30, ['preferred_age_min' => 30, 'preferred_age_max' => 32]);

        $this->assertSame(0, $viewer->matchScoreFor($this->member(60), $this->only('age')));
    }

    public function test_qualification_scores(): void
    {
        $this->withoutBoosts();
        $weights = $this->only('qualification');
        $viewer = $this->member(30, ['qualification' => Qualification::Degree]);

        $this->assertSame(100, $viewer->matchScoreFor($this->member(30, ['qualification' => Qualification::Degree]), $weights));
        $this->assertSame(50, $viewer->matchScoreFor($this->member(30, ['qualification' => Qualification::Master]), $weights));

        $diplomaViewer = $this->member(30, ['qualification' => Qualification::Diploma]);
        $this->assertSame(0, $diplomaViewer->matchScoreFor($this->member(30, ['qualification' => Qualification::Master]), $weights));

        $this->assertSame(0, $viewer->matchScoreFor($this->member(30, ['qualification' => null]), $weights));

        $unknownViewer = $this->member(30, ['qualification' => null]);
        $this->assertSame(0, $unknownViewer->matchScoreFor($this->member(30), $weights));
    }

    public function test_boosts_add_and_score_is_capped(): void
    {
        $this->freezeSecond();
        $interest = Interest::factory()->create();
        $viewer = $this->withInterests($this->member(30), [$interest]);

        $twin = $this->withInterests($this->member(30, ['verified_at' => now(), 'last_active_at' => now()]), [$interest]);
        $this->assertSame(100, $viewer->matchScoreFor($twin, Setting::matchWeights()));

        $weights = $this->only('age', 10);
        $viewer->load('interests');
        $verifiedAndActive = $this->member(30, ['verified_at' => now(), 'last_active_at' => now()->subDay()]);
        $this->assertSame(15, $viewer->matchScoreFor($verifiedAndActive, $weights));

        $stale = $this->member(30, ['verified_at' => now(), 'last_active_at' => now()->subDays(4)]);
        $this->assertSame(12, $viewer->matchScoreFor($stale, $weights));

        $boundary = $this->member(30, ['verified_at' => now(), 'last_active_at' => now()->subDays(3)]);
        $this->assertSame(15, $viewer->matchScoreFor($boundary, $weights));
    }

    public function test_staff_weights_change_the_score(): void
    {
        $this->withoutBoosts();
        $viewer = $this->member(30, ['languages' => [Language::English], 'home_dzongkhag' => Dzongkhag::Thimphu]);
        $candidate = $this->member(30, ['languages' => [Language::Nepali], 'home_dzongkhag' => Dzongkhag::Paro, 'qualification' => Qualification::Grade10]);
        $viewer->load('interests');
        $candidate->load('interests');

        $before = $viewer->matchScoreFor($candidate, Setting::matchWeights());

        Setting::writeMatchWeights([...Setting::matchWeights(), 'purpose' => 0, 'interests' => 55]);
        $after = $viewer->matchScoreFor($candidate, Setting::matchWeights());

        $this->assertSame(30, $before - $after);
    }

    public function test_scoring_runs_no_queries_when_interests_are_loaded(): void
    {
        $interest = Interest::factory()->create();
        $viewer = $this->withInterests($this->member(), [$interest]);
        $candidate = $this->withInterests($this->member(), [$interest]);
        $weights = Setting::matchWeights();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $viewer->matchScoreFor($candidate, $weights);

        $this->assertSame(0, $queries);
    }
}
