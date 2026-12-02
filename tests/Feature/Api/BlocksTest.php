<?php

namespace Tests\Feature\Api;

use App\Models\Block;
use App\Models\Interest;
use App\Models\Photo;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlocksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $payload
     */
    private function block(User $member, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($member))->postJson(route('blocks.store'), $payload);
    }

    public function test_requires_token(): void
    {
        $this->postJson(route('blocks.store'), ['member_id' => 1])->assertUnauthorized();
    }

    public function test_unfinished_member_gets_409(): void
    {
        $member = User::factory()->unfinished()->create();

        $this->block($member, ['member_id' => 1])
            ->assertConflict()
            ->assertExactJson(['message' => 'Finish your profile first.']);
    }

    public function test_blocks_member_returns_201_then_200(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();

        $first = $this->block($member, ['member_id' => $other->id])->assertCreated();
        $second = $this->block($member, ['member_id' => $other->id])->assertOk();

        foreach ([$first, $second] as $response) {
            $response->assertJsonStructure(['data' => ['member_id', 'blocked_at']])
                ->assertJsonPath('data.member_id', $other->id);
            $this->assertSame(
                Block::first()->created_at->toIso8601String(),
                $response->json('data.blocked_at'),
            );
        }

        $this->assertDatabaseCount('blocks', 1);
    }

    public function test_can_block_banned_or_already_blocking_member(): void
    {
        $member = User::factory()->create();
        $banned = User::factory()->banned()->create();
        $blocker = User::factory()->create();
        Block::factory()->create(['blocker_id' => $blocker->id, 'blocked_id' => $member->id]);

        $this->block($member, ['member_id' => $banned->id])->assertCreated();
        $this->block($member, ['member_id' => $blocker->id])->assertCreated();

        $this->assertDatabaseHas('blocks', ['blocker_id' => $member->id, 'blocked_id' => $blocker->id]);
        $this->assertDatabaseHas('blocks', ['blocker_id' => $blocker->id, 'blocked_id' => $member->id]);
    }

    /**
     * @param  callable(User): mixed  $memberId
     */
    #[DataProvider('invalidTargets')]
    public function test_rejects_invalid_targets(?callable $memberId, string $message): void
    {
        $member = User::factory()->create();
        $payload = $memberId === null ? [] : ['member_id' => $memberId($member)];

        $response = $this->block($member, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_id');

        if ($message !== '') {
            $this->assertSame([$message], $response->json('errors.member_id'));
        }

        $this->assertDatabaseCount('blocks', 0);
    }

    /**
     * @return array<string, array{?callable, string}>
     */
    public static function invalidTargets(): array
    {
        return [
            'yourself' => [fn (User $member) => $member->id, "You can't block yourself."],
            'yourself with a plus sign' => [fn (User $member) => '+'.$member->id, "You can't block yourself."],
            'unknown member' => [fn () => 999999, "This member isn't available."],
            'not a number' => [fn () => 'abc', ''],
            'missing' => [null, ''],
        ];
    }

    public function test_blocked_member_disappears_from_matches_list(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        Photo::factory()->approved()->for($other)->create();
        $other->interests()->attach(Interest::factory()->create());
        UserMatch::factory()->create(['user_one_id' => $member->id, 'user_two_id' => $other->id]);

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenFor($member))->getJson(route('matches.index'))
            ->assertOk()->assertJsonCount(1, 'data');

        $this->block($member, ['member_id' => $other->id])->assertCreated();

        foreach ([$member, $other] as $side) {
            $this->app['auth']->forgetGuards();
            $this->withToken($this->tokenFor($side))->getJson(route('matches.index'))
                ->assertOk()->assertJsonCount(0, 'data');
        }

        $this->assertDatabaseCount('matches', 1);
    }
}
