<?php

namespace Tests\Feature\Models;

use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Models\Block;
use App\Models\Photo;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BlockTest extends TestCase
{
    use RefreshDatabase;

    public function test_mass_assignment_ignores_blocker(): void
    {
        $block = new Block(['blocker_id' => 99, 'blocked_id' => 7]);

        $this->assertNull($block->blocker_id);
        $this->assertSame(7, $block->blocked_id);
    }

    public function test_blocks_given_sets_the_blocker(): void
    {
        [$blocker, $blocked] = User::factory()->count(2)->create()->all();

        $block = $blocker->blocksGiven()->create(['blocked_id' => $blocked->id]);

        $this->assertSame($blocker->id, $block->fresh()->blocker_id);
        $this->assertSame($blocked->id, $block->fresh()->blocked_id);
    }

    /**
     * A member who appears in the deck of an opposite-gender member built by the same helper, and vice versa.
     */
    private function member(Gender $gender, Gender $interestedIn): User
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
            ]);

        Photo::factory()->approved()->for($member)->create();

        return $member;
    }

    /**
     * @return array{User, User}
     */
    private function pair(): array
    {
        return [$this->member(Gender::Woman, Gender::Man), $this->member(Gender::Man, Gender::Woman)];
    }

    public function test_block_is_idempotent(): void
    {
        [$a, $b] = $this->pair();

        $first = $a->block($b->id);
        $second = $a->block($b->id);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('blocks', 1);
        $this->assertDatabaseHas('blocks', ['blocker_id' => $a->id, 'blocked_id' => $b->id]);
    }

    public function test_block_removes_each_from_the_others_deck(): void
    {
        [$a, $b] = $this->pair();

        $this->assertTrue(User::query()->inDeckOf($a)->whereKey($b->id)->exists());
        $this->assertTrue(User::query()->inDeckOf($b)->whereKey($a->id)->exists());

        $a->block($b->id);

        $this->assertFalse(User::query()->inDeckOf($a)->whereKey($b->id)->exists());
        $this->assertFalse(User::query()->inDeckOf($b)->whereKey($a->id)->exists());
    }

    public function test_block_hides_match_without_deleting(): void
    {
        [$a, $b] = $this->pair();
        UserMatch::between($a, $b);
        $a->swipesGiven()->create(['target_id' => $b->id, 'action' => 'like']);

        $this->assertCount(1, UserMatch::visibleTo($a)->get());
        $this->assertCount(1, UserMatch::visibleTo($b)->get());

        $a->block($b->id);

        $this->assertCount(0, UserMatch::visibleTo($a)->get());
        $this->assertCount(0, UserMatch::visibleTo($b)->get());
        $this->assertDatabaseCount('matches', 1);
        $this->assertDatabaseCount('swipes', 1);
    }

    public function test_block_rejects_self_and_unknown_members(): void
    {
        [$a] = $this->pair();

        foreach ([[$a->id, "You can't block yourself."], [999999, "This member isn't available."]] as [$id, $message]) {
            try {
                $a->block($id);
                $this->fail('Expected a ValidationException.');
            } catch (ValidationException $e) {
                $this->assertSame([$message], $e->errors()['member_id']);
            }
        }

        $this->assertDatabaseCount('blocks', 0);
    }
}
