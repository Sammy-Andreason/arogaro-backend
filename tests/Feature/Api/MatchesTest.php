<?php

namespace Tests\Feature\Api;

use App\Enums\AccountStatus;
use App\Models\Block;
use App\Models\Interest;
use App\Models\Photo;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MatchesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function listMatches(User $viewer, array $query = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($viewer))->getJson(route('matches.index', $query));
    }

    /**
     * Match the viewer with a new member who has one approved photo and one interest.
     */
    private function matchWithNewMember(User $viewer, ?User $member = null): UserMatch
    {
        $member ??= User::factory()->create();
        Photo::factory()->approved()->for($member)->create();
        $member->interests()->attach(Interest::factory()->create());

        return UserMatch::factory()->create(['user_one_id' => $viewer->id, 'user_two_id' => $member->id]);
    }

    public function test_requires_token(): void
    {
        $this->getJson(route('matches.index'))->assertUnauthorized();
    }

    public function test_lists_matches_newest_first_with_public_cards(): void
    {
        $viewer = User::factory()->create();
        $oldest = $this->matchWithNewMember($viewer);
        $this->travel(1)->hours();
        $newest = $this->matchWithNewMember($viewer);
        $this->travel(-30)->minutes();
        $middle = $this->matchWithNewMember($viewer);

        $pending = Photo::factory()->for($middle->otherUser($viewer))->create();

        $response = $this->listMatches($viewer)->assertOk();

        $this->assertSame([$newest->id, $middle->id, $oldest->id], $response->json('data.*.id'));
        $this->assertSame(
            array_map(fn (UserMatch $match): int => $match->otherUser($viewer)->id, [$newest, $middle, $oldest]),
            $response->json('data.*.member.id'),
        );
        $this->assertNotContains($viewer->id, $response->json('data.*.member.id'));
        $this->assertSame($newest->created_at->toIso8601String(), $response->json('data.0.matched_at'));

        foreach ($response->json('data.*.member') as $card) {
            $this->assertArrayNotHasKey('phone', $card);
            $this->assertArrayNotHasKey('last_name', $card);
            $this->assertArrayNotHasKey('birthday', $card);
            $this->assertCount(1, $card['photos']);
            $this->assertCount(1, $card['interests']);
        }
        $this->assertNotContains($pending->id, $response->json('data.*.member.photos.*.id'));
    }

    public function test_hides_matches_with_inactive_or_blocked_members(): void
    {
        $viewer = User::factory()->create();
        $visible = $this->matchWithNewMember($viewer);
        $this->matchWithNewMember($viewer, User::factory()->banned()->create());
        $this->matchWithNewMember($viewer, User::factory()->suspended()->create());
        $blockedByViewer = $this->matchWithNewMember($viewer)->otherUser($viewer);
        $blockedViewer = $this->matchWithNewMember($viewer)->otherUser($viewer);
        Block::factory()->create(['blocker_id' => $viewer->id, 'blocked_id' => $blockedByViewer->id]);
        Block::factory()->create(['blocker_id' => $blockedViewer->id, 'blocked_id' => $viewer->id]);

        $this->listMatches($viewer)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);
        $this->assertSame(5, UserMatch::count());
    }

    public function test_reactivated_member_reappears(): void
    {
        $viewer = User::factory()->create();
        $match = $this->matchWithNewMember($viewer);
        $other = $match->otherUser($viewer);

        $other->changeStatus(AccountStatus::Banned);
        $this->listMatches($viewer)->assertOk()->assertJsonCount(0, 'data');

        $other->changeStatus(AccountStatus::Active);
        $this->listMatches($viewer)->assertOk()->assertJsonPath('data.0.id', $match->id);
    }

    public function test_paginates(): void
    {
        $viewer = User::factory()->create();
        foreach (range(1, 5) as $minute) {
            $this->travel(1)->minutes();
            $this->matchWithNewMember($viewer);
        }

        $pages = collect([1, 2, 3])->map(fn (int $page) => $this->listMatches($viewer, ['per_page' => 2, 'page' => $page])->assertOk());

        $pages[0]->assertJsonPath('meta.total', 5)->assertJsonPath('meta.last_page', 3)->assertJsonCount(2, 'data');
        $pages[2]->assertJsonCount(1, 'data');
        $ids = $pages->flatMap(fn (TestResponse $page): array => $page->json('data.*.id'));
        $this->assertCount(5, $ids->unique());
        $this->assertStringContainsString('per_page=2', $pages[0]->json('links.next'));
    }

    public function test_validates_paging(): void
    {
        $viewer = User::factory()->create();

        $this->listMatches($viewer, ['per_page' => 51])->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->listMatches($viewer, ['page' => 0])->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_member_with_only_hidden_matches_gets_empty_list(): void
    {
        $viewer = User::factory()->create();
        $this->matchWithNewMember($viewer, User::factory()->banned()->create());

        $this->listMatches($viewer)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }

    public function test_query_count_is_constant(): void
    {
        $viewer = User::factory()->create();
        $addMatches = fn (int $count) => collect(range(1, $count))->each(fn () => $this->matchWithNewMember($viewer));

        $addMatches(2);
        $this->listMatches($viewer)->assertOk();

        $countQueries = function () use ($viewer): int {
            $queries = 0;
            DB::listen(function () use (&$queries): void {
                $queries++;
            });
            $this->listMatches($viewer)->assertOk();

            return $queries;
        };

        $withTwo = $countQueries();
        $addMatches(4);
        $withSix = $countQueries();

        $this->assertSame($withTwo, $withSix);
    }
}
