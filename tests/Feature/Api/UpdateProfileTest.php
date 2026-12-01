<?php

namespace Tests\Feature\Api;

use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\Language;
use App\Enums\Purpose;
use App\Enums\Qualification;
use App\Models\Interest;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function completeProfile(): array
    {
        return [
            'first_name' => 'Pema',
            'birthday' => now()->subYears(25)->toDateString(),
            'gender' => 'woman',
            'interested_in' => ['man'],
            'home_dzongkhag' => 'paro',
            'purpose' => 'here_to_date',
        ];
    }

    public function test_requires_token(): void
    {
        $this->putJson(route('me.update'), ['first_name' => 'Karma'])->assertUnauthorized();
    }

    public function test_partial_update_changes_only_sent_fields(): void
    {
        $member = User::factory()->create(['last_name' => 'Dorji', 'bio' => 'Hello there']);
        $gender = $member->gender;

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), ['first_name' => 'Karma'])
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Karma');

        $member->refresh();
        $this->assertSame('Karma', $member->first_name);
        $this->assertSame('Dorji', $member->last_name);
        $this->assertSame($gender, $member->gender);
        $this->assertSame('Hello there', $member->bio);
    }

    public function test_updates_every_profile_field(): void
    {
        $member = User::factory()->create();
        $interests = Interest::factory()->count(3)->create();
        $birthday = now()->subYears(30)->toDateString();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), [
                'first_name' => 'Sonam',
                'middle_name' => 'Wangmo',
                'last_name' => 'Choden',
                'birthday' => $birthday,
                'gender' => 'man',
                'interested_in' => ['woman', 'nonbinary'],
                'home_dzongkhag' => 'bumthang',
                'purpose' => 'open_to_chat',
                'qualification' => 'master',
                'languages' => ['english', 'dzongkha'],
                'interests' => $interests->pluck('id')->all(),
                'bio' => 'Hiking and tea.',
            ])
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Sonam')
            ->assertJsonPath('data.middle_name', 'Wangmo')
            ->assertJsonPath('data.last_name', 'Choden')
            ->assertJsonPath('data.birthday', $birthday)
            ->assertJsonPath('data.gender', 'man')
            ->assertJsonPath('data.interested_in', ['woman', 'nonbinary'])
            ->assertJsonPath('data.home_dzongkhag', 'bumthang')
            ->assertJsonPath('data.purpose', 'open_to_chat')
            ->assertJsonPath('data.qualification', 'master')
            ->assertJsonPath('data.languages', ['english', 'dzongkha'])
            ->assertJsonPath('data.bio', 'Hiking and tea.')
            ->assertJsonCount(3, 'data.interests');

        $member->refresh();
        $this->assertSame('Sonam', $member->first_name);
        $this->assertSame('Wangmo', $member->middle_name);
        $this->assertSame('Choden', $member->last_name);
        $this->assertSame($birthday, $member->birthday->toDateString());
        $this->assertSame(Gender::Man, $member->gender);
        $this->assertFalse($member->interested_in_men);
        $this->assertTrue($member->interested_in_women);
        $this->assertTrue($member->interested_in_nonbinary);
        $this->assertSame(Dzongkhag::Bumthang, $member->home_dzongkhag);
        $this->assertSame(Purpose::OpenToChat, $member->purpose);
        $this->assertSame(Qualification::Master, $member->qualification);
        $this->assertSame([Language::English, Language::Dzongkha], $member->languages->all());
        $this->assertSame('Hiking and tea.', $member->bio);
        $this->assertEqualsCanonicalizing(
            $interests->pluck('id')->all(),
            $member->interests()->pluck('interests.id')->all(),
        );
    }

    public function test_omitting_interests_keeps_them(): void
    {
        $member = User::factory()->create();
        $member->interests()->attach(Interest::factory()->count(2)->create());

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), ['bio' => 'New bio'])
            ->assertOk()
            ->assertJsonCount(2, 'data.interests');
        $this->assertSame(2, $member->interests()->count());

        $this->app['auth']->forgetGuards();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), ['interests' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data.interests');
        $this->assertSame(0, $member->interests()->count());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function test_messages_are_written_for_members(): void
    {
        $member = User::factory()->create();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), ['birthday' => now()->subYears(17)->toDateString(), 'interested_in' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'birthday' => 'You must be at least 18 to use AroGaro.',
                'interested_in' => "Choose at least one gender you'd like to meet.",
            ]);
    }

    #[DataProvider('invalidPayloads')]
    public function test_rejects_invalid_values(array $payload, string $errorKey): void
    {
        $member = User::factory()->create();

        if (isset($payload['birthday_age'])) {
            $payload['birthday'] = now()->subYears($payload['birthday_age'])->toDateString();
            unset($payload['birthday_age']);
        }

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKey);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'under age' => [['birthday_age' => 17], 'birthday'],
            'birthday format' => [['birthday' => '01-02-1999'], 'birthday'],
            'unknown gender' => [['gender' => 'robot'], 'gender'],
            'empty interested_in' => [['interested_in' => []], 'interested_in'],
            'duplicate interested_in' => [['interested_in' => ['man', 'man']], 'interested_in.0'],
            'unknown dzongkhag' => [['home_dzongkhag' => 'delhi'], 'home_dzongkhag'],
            'unknown language' => [['languages' => ['klingon']], 'languages.0'],
            'unknown interest' => [['interests' => [999999]], 'interests.0'],
            'non-numeric interest' => [['interests' => ['abc']], 'interests.0'],
            'too many interests' => [['interests' => range(1, 11)], 'interests'],
            'long bio' => [['bio' => str_repeat('a', 501)], 'bio'],
            'blank first name' => [['first_name' => ''], 'first_name'],
        ];
    }

    public function test_non_numeric_interest_id_never_reaches_the_database(): void
    {
        $member = User::factory()->create();
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), ['interests' => ['abc']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('interests.0');

        $this->assertEmpty(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from "interests"') || str_contains($sql, 'from `interests`')));
    }

    public function test_required_fields_cannot_be_cleared(): void
    {
        $member = User::factory()->create();
        $before = $member->only(['gender', 'purpose', 'home_dzongkhag', 'birthday', 'interested_in_men', 'interested_in_women', 'interested_in_nonbinary']);

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), [
                'gender' => null,
                'purpose' => null,
                'home_dzongkhag' => null,
                'birthday' => null,
                'interested_in' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['gender', 'purpose', 'home_dzongkhag', 'birthday', 'interested_in']);

        $this->assertEquals($before, $member->fresh()->only(array_keys($before)));
    }

    public function test_protected_fields_are_ignored(): void
    {
        $member = User::factory()->verified()->create();
        $before = $member->only(['phone', 'status', 'onboarded_at', 'verified_at', 'email']);

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), [
                'phone' => '+97577000000',
                'status' => 'banned',
                'onboarded_at' => null,
                'verified_at' => null,
                'email' => 'someone@example.com',
            ])
            ->assertOk();

        $this->assertEquals($before, $member->fresh()->only(array_keys($before)));
    }

    public function test_onboarding_completes_only_when_profile_and_photo_are_present(): void
    {
        $this->freezeSecond();
        $member = User::factory()->unfinished()->create();
        Photo::factory()->for($member)->create();
        $profile = $this->completeProfile();
        $withoutPurpose = array_diff_key($profile, ['purpose' => true]);

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), $withoutPurpose)
            ->assertOk()
            ->assertJsonPath('data.onboarded', false);
        $this->assertNull($member->fresh()->onboarded_at);

        $this->app['auth']->forgetGuards();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), ['purpose' => $profile['purpose']])
            ->assertOk()
            ->assertJsonPath('data.onboarded', true);
        $this->assertEquals(now(), $member->fresh()->onboarded_at);

        $this->travel(1)->day();
        $this->app['auth']->forgetGuards();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), ['bio' => 'Later edit'])
            ->assertOk();
        $this->assertEquals(now()->subDay(), $member->fresh()->onboarded_at);
    }

    public function test_profile_without_photo_is_not_onboarded(): void
    {
        $member = User::factory()->unfinished()->create();

        $this->withToken($this->tokenFor($member))
            ->putJson(route('me.update'), $this->completeProfile())
            ->assertOk()
            ->assertJsonPath('data.onboarded', false);

        $this->assertNull($member->fresh()->onboarded_at);
    }
}
