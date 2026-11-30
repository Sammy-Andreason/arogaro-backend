<?php

namespace Tests\Feature\Models;

use App\Enums\AccountStatus;
use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\ZodiacSign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_member_defaults_to_active_and_thimphu_preference(): void
    {
        $user = User::factory()->unfinished()->create()->fresh();

        $this->assertSame(AccountStatus::Active, $user->status);
        $this->assertSame([Dzongkhag::Thimphu], $user->preferred_dzongkhags->all());
    }

    public function test_mass_assignment_ignores_moderation_fields(): void
    {
        $user = User::factory()->unfinished()->create()->fresh();
        $original = $user->only(['status', 'verified_at', 'onboarded_at', 'phone']);

        $user->fill([
            'status' => 'banned',
            'verified_at' => now(),
            'onboarded_at' => now(),
            'phone' => '+97577000000',
        ]);

        $this->assertEquals($original, $user->only(['status', 'verified_at', 'onboarded_at', 'phone']));
    }

    public function test_discoverable_excludes_banned_suspended_and_unfinished_members(): void
    {
        $active = User::factory()->create();
        User::factory()->banned()->create();
        User::factory()->suspended()->create();
        User::factory()->unfinished()->create();

        $this->assertSame([$active->id], User::discoverable()->pluck('id')->all());
    }

    public function test_interested_in_genders_lists_only_flagged_genders(): void
    {
        $user = User::factory()->interestedIn(Gender::Woman, Gender::Nonbinary)->create();

        $this->assertSame([Gender::Woman, Gender::Nonbinary], $user->interestedInGenders());
    }

    public function test_age_and_zodiac_come_from_birthday(): void
    {
        $this->travelTo('2026-11-30');

        $user = User::factory()->create(['birthday' => '1998-08-01']);

        $this->assertSame(28, $user->age);
        $this->assertSame(ZodiacSign::Leo, $user->zodiacSign);
    }
}
