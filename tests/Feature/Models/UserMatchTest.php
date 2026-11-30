<?php

namespace Tests\Feature\Models;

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
}
