<?php

namespace Tests\Feature\Models;

use App\Enums\AccountStatus;
use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\Purpose;
use App\Enums\ZodiacSign;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_suspending_banned_member_keeps_the_ban(): void
    {
        $member = User::factory()->banned()->create();

        $this->assertFalse($member->changeStatus(AccountStatus::Suspended));

        $this->assertSame(AccountStatus::Banned, $member->status);
        $this->assertSame(AccountStatus::Banned, $member->fresh()->status);
    }

    public function test_stale_copy_cannot_suspend_member_banned_elsewhere(): void
    {
        $stale = User::factory()->create();
        User::findOrFail($stale->id)->changeStatus(AccountStatus::Banned);

        $this->assertFalse($stale->changeStatus(AccountStatus::Suspended));

        $this->assertSame(AccountStatus::Banned, $stale->status);
        $this->assertSame(AccountStatus::Banned, $stale->fresh()->status);
    }

    public function test_banned_member_can_still_be_reactivated(): void
    {
        $member = User::factory()->banned()->create();

        $this->assertTrue($member->changeStatus(AccountStatus::Active));

        $this->assertSame(AccountStatus::Active, $member->fresh()->status);
    }

    #[DataProvider('lockedOutStatuses')]
    public function test_locking_a_member_out_revokes_all_api_tokens(AccountStatus $status): void
    {
        $member = User::factory()->create();
        $member->createToken('one');
        $member->createToken('two');

        $member->changeStatus($status);

        $this->assertSame(0, $member->tokens()->count());
    }

    /**
     * @return array<string, array{AccountStatus}>
     */
    public static function lockedOutStatuses(): array
    {
        return [
            'banned' => [AccountStatus::Banned],
            'suspended' => [AccountStatus::Suspended],
        ];
    }

    public function test_reactivating_keeps_tokens(): void
    {
        $member = User::factory()->create();
        $member->createToken('one');

        $member->changeStatus(AccountStatus::Active);

        $this->assertSame(1, $member->tokens()->count());
    }

    public function test_refused_suspension_of_banned_member_still_revokes_tokens(): void
    {
        $member = User::factory()->banned()->create();
        $member->createToken('one');

        $this->assertFalse($member->changeStatus(AccountStatus::Suspended));
        $this->assertSame(0, $member->tokens()->count());
    }

    public function test_sign_in_with_verified_phone_creates_a_verified_member(): void
    {
        $member = User::signInWithVerifiedPhone('+97517123456');

        $this->assertTrue($member->wasRecentlyCreated);
        $this->assertNotNull($member->fresh()->phone_verified_at);
        $this->assertSame(AccountStatus::Active, $member->fresh()->status);
    }

    public function test_sign_in_with_verified_phone_reuses_and_stamps_an_existing_member(): void
    {
        $existing = User::factory()->create(['phone' => '+97517123456']);
        $existing->forceFill(['phone_verified_at' => null])->save();

        $member = User::signInWithVerifiedPhone('+97517123456');

        $this->assertFalse($member->wasRecentlyCreated);
        $this->assertTrue($member->is($existing));
        $this->assertSame(1, User::count());
        $this->assertNotNull($existing->fresh()->phone_verified_at);
    }

    public function test_complete_onboarding_if_ready_sets_once(): void
    {
        $member = User::factory()->unfinished()->create([
            'first_name' => 'Pema',
            'birthday' => now()->subYears(25)->toDateString(),
            'gender' => Gender::Woman,
            'interested_in_men' => true,
            'home_dzongkhag' => Dzongkhag::Paro,
            'purpose' => Purpose::HereToDate,
        ]);
        Photo::factory()->for($member)->create();
        $stale = User::find($member->id);

        $this->assertTrue($member->completeOnboardingIfReady());
        $stored = User::whereKey($member->id)->value('onboarded_at');
        $this->assertNotNull($stored);

        $this->travel(1)->day();

        $this->assertFalse($stale->completeOnboardingIfReady());
        $this->assertEquals($member->onboarded_at, $stale->onboarded_at);
        $this->assertEquals($stored, User::whereKey($member->id)->value('onboarded_at'));
    }

    #[DataProvider('onboardingRequirements')]
    public function test_is_ready_for_onboarding_requires_each_field(string $requirement): void
    {
        $member = User::factory()->unfinished()->create([
            'first_name' => 'Pema',
            'birthday' => now()->subYears(25)->toDateString(),
            'gender' => Gender::Woman,
            'interested_in_men' => true,
            'home_dzongkhag' => Dzongkhag::Paro,
            'purpose' => Purpose::HereToDate,
        ]);
        Photo::factory()->for($member)->create();

        $this->assertTrue($member->fresh()->isReadyForOnboarding());

        match ($requirement) {
            'interested_in' => $member->forceFill([
                'interested_in_men' => false,
                'interested_in_women' => false,
                'interested_in_nonbinary' => false,
            ])->save(),
            'photo' => $member->photos()->delete(),
            default => $member->forceFill([$requirement => null])->save(),
        };

        $this->assertFalse($member->fresh()->isReadyForOnboarding());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function onboardingRequirements(): array
    {
        return [
            'first_name' => ['first_name'],
            'birthday' => ['birthday'],
            'gender' => ['gender'],
            'home_dzongkhag' => ['home_dzongkhag'],
            'purpose' => ['purpose'],
            'interested_in' => ['interested_in'],
            'photo' => ['photo'],
        ];
    }
}
