<?php

namespace Tests\Feature\Api\Auth;

use App\Enums\AccountStatus;
use App\Models\PhoneOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VerifyOtpTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+97517123456';

    private function verify(string $code, string $phone = self::PHONE, array $extra = []): TestResponse
    {
        return $this->postJson(route('auth.otp.verify'), ['phone' => $phone, 'code' => $code] + $extra);
    }

    private function issueCode(string $phone = self::PHONE): string
    {
        return PhoneOtp::issue($phone);
    }

    private function memberWithStatus(AccountStatus $status): User
    {
        $member = User::factory()->create(['phone' => self::PHONE]);
        $member->forceFill(['status' => $status])->save();

        return $member;
    }

    public function test_new_phone_creates_unfinished_member_and_returns_token(): void
    {
        $response = $this->verify($this->issueCode())
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('new_member', true)
            ->assertJsonPath('user.onboarded', false)
            ->assertJsonPath('user.phone', self::PHONE);

        $member = User::where('phone', self::PHONE)->firstOrFail();
        $this->assertNotNull($member->phone_verified_at);

        $this->app['auth']->forgetGuards();

        $this->withToken($response->json('token'))->getJson(route('me.show'))->assertOk();
    }

    public function test_existing_member_signs_in_without_duplicate(): void
    {
        User::factory()->create(['phone' => self::PHONE]);
        $before = User::count();

        $this->verify($this->issueCode())
            ->assertOk()
            ->assertJsonPath('new_member', false);

        $this->assertSame($before, User::count());
        $this->assertNotNull(User::where('phone', self::PHONE)->first()->phone_verified_at);
    }

    public function test_verify_with_differently_formatted_phone_signs_into_same_member(): void
    {
        $code = $this->issueCode();

        $this->verify($code, '0097517123456')
            ->assertOk()
            ->assertJsonPath('user.phone', self::PHONE);
    }

    public function test_wrong_code_returns_422_on_code(): void
    {
        $this->issueCode();

        $this->verify('000000')
            ->assertUnprocessable()
            ->assertJsonPath('errors.code', ['The code is invalid or has expired.']);
    }

    public function test_fifth_wrong_attempt_reports_too_many_attempts(): void
    {
        $this->issueCode();

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->verify('000000')->assertJsonPath('errors.code', ['The code is invalid or has expired.']);
        }

        $this->verify('000000')
            ->assertUnprocessable()
            ->assertJsonPath('errors.code', ['Too many incorrect attempts. Request a new code.']);
    }

    /**
     * @return array<string, array{AccountStatus, string}>
     */
    public static function lockedOutStatuses(): array
    {
        return [
            'banned' => [AccountStatus::Banned, 'This account has been banned.'],
            'suspended' => [AccountStatus::Suspended, 'This account is suspended.'],
        ];
    }

    #[DataProvider('lockedOutStatuses')]
    public function test_locked_out_member_is_refused_without_token(AccountStatus $status, string $message): void
    {
        $this->memberWithStatus($status);

        $this->verify($this->issueCode())
            ->assertForbidden()
            ->assertExactJson(['message' => $message, 'status' => $status->value]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_device_name_names_the_token(): void
    {
        $this->verify($this->issueCode(), self::PHONE, ['device_name' => 'Pixel 9'])->assertOk();

        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'Pixel 9']);
    }

    public function test_token_defaults_to_mobile_name(): void
    {
        $this->verify($this->issueCode())->assertOk();

        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'mobile']);
    }

    public function test_verify_is_throttled_per_phone(): void
    {
        $this->freezeSecond();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->verify('000000')->assertStatus(422);
        }

        $this->verify('000000')->assertStatus(429);
    }
}
