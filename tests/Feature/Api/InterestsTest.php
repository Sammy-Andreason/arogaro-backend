<?php

namespace Tests\Feature\Api;

use App\Models\Interest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_token(): void
    {
        $this->getJson(route('interests.index'))->assertUnauthorized();
    }

    public function test_lists_interests_by_name(): void
    {
        Interest::factory()->create(['name' => 'Music']);
        Interest::factory()->create(['name' => 'Art']);
        Interest::factory()->create(['name' => 'Chess']);
        $member = User::factory()->create();

        $this->withToken($member->createToken('test')->plainTextToken)
            ->getJson(route('interests.index'))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.*.name', ['Art', 'Chess', 'Music'])
            ->assertJsonStructure(['data' => [['id', 'name']]]);
    }
}
