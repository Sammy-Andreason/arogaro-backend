<?php

namespace Tests\Feature\Api;

use App\Enums\AccountStatus;
use App\Models\Interest;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_token(): void
    {
        $this->getJson(route('me.show'))->assertUnauthorized();
    }

    public function test_requires_token_without_an_accept_header(): void
    {
        $this->get(route('me.show'))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_returns_current_member(): void
    {
        $member = User::factory()->create(['first_name' => 'Tshering']);

        $this->withToken($this->tokenFor($member))->getJson(route('me.show'))
            ->assertOk()
            ->assertJsonPath('data.id', $member->id)
            ->assertJsonPath('data.phone', $member->phone)
            ->assertJsonPath('data.first_name', 'Tshering')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.onboarded', $member->isOnboarded())
            ->assertJsonPath('data.verified', $member->isVerified());
    }

    public function test_returns_full_profile(): void
    {
        $member = User::factory()->create();
        $member->interests()->attach(Interest::factory()->count(2)->create());
        $approved = Photo::factory()->for($member)->approved()->create(['position' => 2]);
        $rejected = Photo::factory()->for($member)->rejected()->create(['position' => 1]);

        $this->withToken($this->tokenFor($member))->getJson(route('me.show'))
            ->assertOk()
            ->assertJsonPath('data.birthday', $member->birthday->toDateString())
            ->assertJsonPath('data.age', $member->age)
            ->assertJsonPath('data.zodiac_sign', $member->zodiacSign->value)
            ->assertJsonPath('data.gender', $member->gender->value)
            ->assertJsonPath('data.interested_in', collect($member->interestedInGenders())->pluck('value')->all())
            ->assertJsonPath('data.home_dzongkhag', $member->home_dzongkhag->value)
            ->assertJsonPath('data.purpose', $member->purpose->value)
            ->assertJsonPath('data.qualification', $member->qualification->value)
            ->assertJsonPath('data.languages', $member->languages->map->value->values()->all())
            ->assertJsonPath('data.bio', $member->bio)
            ->assertJsonCount(2, 'data.interests')
            ->assertJsonStructure(['data' => ['interests' => [['id', 'name']]]])
            ->assertJsonCount(2, 'data.photos')
            ->assertJsonPath('data.photos.0.id', $rejected->id)
            ->assertJsonPath('data.photos.0.position', 1)
            ->assertJsonPath('data.photos.0.status', 'rejected')
            ->assertJsonPath('data.photos.0.rejection_reason', $rejected->rejection_reason)
            ->assertJsonPath('data.photos.1.url', $approved->url);
    }

    public function test_returns_unfinished_member_without_errors(): void
    {
        $member = User::factory()->unfinished()->create();

        $this->withToken($this->tokenFor($member))->getJson(route('me.show'))
            ->assertOk()
            ->assertJsonPath('data.gender', null)
            ->assertJsonPath('data.birthday', null)
            ->assertJsonPath('data.age', null)
            ->assertJsonPath('data.zodiac_sign', null)
            ->assertJsonPath('data.languages', [])
            ->assertJsonPath('data.interested_in', [])
            ->assertJsonPath('data.interests', [])
            ->assertJsonPath('data.photos', [])
            ->assertJsonPath('data.onboarded', false);
    }

    public function test_token_of_suspended_member_is_refused_and_revoked(): void
    {
        $member = User::factory()->create();
        $token = $this->tokenFor($member);
        $member->forceFill(['status' => AccountStatus::Suspended])->save();

        $this->withToken($token)->getJson(route('me.show'))
            ->assertForbidden()
            ->assertExactJson(['message' => 'This account is suspended.', 'status' => 'suspended']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_refusing_a_locked_out_member_is_not_reported(): void
    {
        Exceptions::fake();
        $member = User::factory()->create();
        $token = $this->tokenFor($member);
        $member->forceFill(['status' => AccountStatus::Banned])->save();

        $this->withToken($token)->getJson(route('me.show'))->assertForbidden();

        Exceptions::assertNothingReported();
    }

    public function test_records_last_active_at_at_most_every_five_minutes(): void
    {
        $this->travelTo(now()->startOfSecond());
        $member = User::factory()->create();
        $token = $this->tokenFor($member);
        $updatedAt = $member->fresh()->updated_at;

        $this->withToken($token)->getJson(route('me.show'))->assertOk();
        $first = $member->fresh()->last_active_at;
        $this->assertEquals(now(), $first);

        $this->travel(2)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('me.show'))->assertOk();
        $this->assertEquals($first, $member->fresh()->last_active_at);

        $this->travel(4)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('me.show'))->assertOk();
        $this->assertEquals(now(), $member->fresh()->last_active_at);

        $this->assertEquals($updatedAt, $member->fresh()->updated_at);
    }
}
