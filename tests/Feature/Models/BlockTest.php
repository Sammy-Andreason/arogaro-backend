<?php

namespace Tests\Feature\Models;

use App\Models\Block;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
