<?php

namespace Tests\Feature\Models;

use App\Enums\AccountStatus;
use App\Models\Block;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserMatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_between_stores_one_canonical_row_regardless_of_order(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];

        $first = UserMatch::between($b, $a);
        $second = UserMatch::between($a, $b);

        $this->assertSame($first->id, $second->id);
        $this->assertSame($a->id, $first->user_one_id);
        $this->assertSame($b->id, $first->user_two_id);
        $this->assertSame(1, UserMatch::count());
    }

    public function test_involving_returns_matches_on_either_side(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $ab = UserMatch::between($a, $b);
        $ca = UserMatch::between($c, $a);
        UserMatch::between($b, $c);

        $this->assertEqualsCanonicalizing([$ab->id, $ca->id], UserMatch::involving($a)->pluck('id')->all());
    }

    public function test_other_user_returns_the_counterpart(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $match = UserMatch::between($a, $b);

        $this->assertTrue($match->otherUser($a)->is($b));
        $this->assertTrue($match->otherUser($b)->is($a));
    }

    public function test_saving_stores_pair_in_canonical_order(): void
    {
        [$lower, $higher] = User::factory()->count(2)->create()->all();

        $match = UserMatch::factory()->create(['user_one_id' => $higher->id, 'user_two_id' => $lower->id]);

        $this->assertSame([$lower->id, $higher->id], [$match->fresh()->user_one_id, $match->fresh()->user_two_id]);
    }

    public function test_member_ids_are_cast_to_integers(): void
    {
        $match = new UserMatch(['user_one_id' => '3', 'user_two_id' => '12']);

        $this->assertSame(3, $match->user_one_id);
        $this->assertSame(12, $match->user_two_id);
    }

    public function test_visible_to_hides_matches_with_inactive_or_blocked_members(): void
    {
        [$viewer, $visible, $banned, $suspended, $blockedByViewer, $blockedViewer, $stranger] = User::factory()->count(7)->create()->all();
        $kept = UserMatch::between($viewer, $visible);
        UserMatch::between($viewer, $banned);
        UserMatch::between($suspended, $viewer);
        UserMatch::between($viewer, $blockedByViewer);
        UserMatch::between($blockedViewer, $viewer);
        UserMatch::between($visible, $stranger);
        $banned->forceFill(['status' => AccountStatus::Banned])->save();
        $suspended->forceFill(['status' => AccountStatus::Suspended])->save();
        Block::factory()->create(['blocker_id' => $viewer->id, 'blocked_id' => $blockedByViewer->id]);
        Block::factory()->create(['blocker_id' => $blockedViewer->id, 'blocked_id' => $viewer->id]);
        Block::factory()->create(['blocker_id' => $stranger->id, 'blocked_id' => $viewer->id]);

        $this->assertSame([$kept->id], UserMatch::visibleTo($viewer)->pluck('id')->all());
        $this->assertSame(6, UserMatch::count());
    }

    public function test_for_pair_finds_the_row_in_either_order(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $match = UserMatch::between($a, $b);
        UserMatch::between($a, $c);

        $this->assertSame([$match->id], UserMatch::forPair($b->id, $a->id)->pluck('id')->all());
        $this->assertSame([$match->id], UserMatch::forPair($a->id, $b->id)->pluck('id')->all());
    }
}
