# AroGaro MVP Step 3: Phone Sign-in API Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Members sign in (and sign up) from the mobile app with a +975 phone number and a 6-digit one-time code, receive a Sanctum token, and banned or suspended members are locked out.

**Architecture:** Sanctum personal access tokens on the `users` (member) model. One-time codes live in a `phone_otps` table: one row per phone, the code stored as an HMAC, with expiry, an attempt cap and a resend cooldown. Codes go out through an on-demand `OneTimeCode` notification on a custom `SmsChannel`. Until an SMS provider is chosen, that channel writes to the log, and it refuses to run in production. Verifying a code for an unknown phone creates an unfinished member, so sign-in and sign-up are the same call. `User::changeStatus` revokes all tokens whenever a member ends up non-active, and an `EnsureMemberIsActive` middleware refuses any leftover token as defence in depth.

**Tech Stack:** PHP 8.5, Laravel 13.44, Sanctum (installed by `php artisan install:api`), PHPUnit 12, SQLite.

**Spec:** `../docs/mvp-matchmaking.md` (from `backend/`):
- "Sign-in: phone number (+975) with a one-time code".
- API rows `POST /auth/otp/request` and `POST /auth/otp/verify` ("Verify the code and return a Sanctum token").
- Design: `../docs/project-overview.md` §3–4, a 6-digit OTP input with a resend timer and no passwords. v1 is +975 phone only: no email or social sign-in, and the app locks its country picker.

## Global Constraints

- **Sanctum is the only new dependency.**
  - The user approved it on 2026-12-01.
  - Install it with `php artisan install:api --without-migration-prompt --no-interaction`.
  - The installer pins `laravel/sanctum:^4.0` itself. That is the current major, and this is the one accepted exception to "no version constraints".
  - No other packages.
- **API routes:**
  - They live in `routes/api.php` under the prefix **`api/v1`**: add `apiPrefix: 'api/v1'` to `withRouting` in `bootstrap/app.php`; the installer adds the `api:` line itself.
  - The spec's `/auth/otp/request` is therefore served at `/api/v1/auth/otp/request`.
  - Every route is named.
  - Tests call them with `postJson`/`getJson`.
- **Phone format:**
  - Phones are stored as E.164: `+975` followed by 8 digits.
  - The allowed first-two-digit prefixes are in `config('otp.mobile_prefixes')`: `['16', '17', '77']`. Example: `+97517123456`.
- **One-time codes:**
  - Length `config('otp.length')` = **6**.
  - Expires after **5 minutes**.
  - At most **5 verify attempts** per code.
  - Resend cooldown is **60 seconds**.
  - Stored as `hash_hmac('sha256', $phone.'|'.$code, config('app.key'))` and compared with `hash_equals`, never in plain text.
- **Throttles:**
  - Both limiters are defined in `AppServiceProvider::boot` with the numbers in `config/otp.php`.
  - Every `Limit` gets a distinct key prefix (`'phone:'…`, `'ip:'…`).
  - `otp-request`: 5 per hour per phone, plus 100 per hour per IP.
  - `otp-verify`: 10 per minute per phone, plus 60 per minute per IP.
  - Authenticated routes: `throttle:60,1`.
- **Proxies:** `trustProxies` is **not** configured; that waits for the deployment decision. The README must say so, because behind a load balancer every member would share one IP limit.
- **Protected fields:** `phone`, `phone_verified_at`, `status` and `last_active_at` stay non-fillable on `User`. Write them with `forceFill` or a query update.
- **No tokens for staff:** admins (`App\Models\Admin`) do **not** get API tokens; only `User` uses `HasApiTokens`.
- **Generators and tests:**
  - Every Artisan generator runs with `--no-interaction`.
  - Tests are created with `php artisan make:test --phpunit <Name>`, use the `test_` prefix, extend `Tests\TestCase` and use `RefreshDatabase`.
  - API tests go under `tests/Feature/Api/`.
  - Capture codes with `Notification::fake()`, and control time with `$this->freezeSecond()`, `travel()` and `travelTo()`.
  - Any test that makes more than one authenticated request must call `$this->app['auth']->forgetGuards()` between requests, because the Sanctum guard caches the user.
- **Before committing:**
  - Run `vendor/bin/pint --dirty --format agent` before every commit.
  - Commit messages end with:
    ```
    Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
    Claude-Session: https://claude.ai/code/session_01TXFTEWW7G5raNGa3tDhyGb
    ```
- **Branch:** work on `feature/sign-in-api`, never `main`.

## Review Focus

1. **The same phone typed different ways.**
   - These must all reach the same member: `17 12 34 56`, `+975-17123456`, `0097517123456`, `97517123456`.
   - Landlines, the wrong length, letters and non-string input get a 422 on `phone`.
   - Covered in Task 2 by the `BhutanPhoneNumber::normalize` data provider, and in Tasks 3–4.
2. **Guessing codes.** After 5 wrong attempts even the right code is refused until a new code is requested; per-phone verify throttling caps the guess rate. Covered in Tasks 2 and 4.
3. **Stale or reused codes.**
   - A code works once.
   - An older code stops working when a new one is requested.
   - A code older than 5 minutes fails.
   - Covered in Task 2.
4. **Banned or suspended members.**
   - They still get a code, so the API doesn't reveal which accounts exist. But verify returns 403 with no token.
   - Banning or suspending them, from the member page or from a report, deletes their tokens.
   - A leftover token of a non-active member gets 403 and is deleted.
   - Covered in Tasks 1 and 4.
5. **Hammering the request endpoint.**
   - A second request within 60 seconds returns 429 with `resend_in`.
   - The 6th request in an hour for one phone is throttled with a 429 that has **no** `resend_in`.
   - Covered in Task 3.

---

### Task 1: Sanctum, API routing, token revocation on ban

**Files:**
- Install: `php artisan install:api --without-migration-prompt --no-interaction` adds `laravel/sanctum`, `config/sanctum.php`, the `personal_access_tokens` migration and `routes/api.php`.
- Modify:
  - `bootstrap/app.php`
  - `config/sanctum.php`
  - `app/Models/User.php`
  - `app/Enums/AccountStatus.php`
  - `database/factories/UserFactory.php`
  - `README.md`
- Test:
  - `tests/Feature/Models/UserTest.php`
  - `tests/Feature/Filament/Resources/UserResourceTest.php`
  - `tests/Feature/Filament/Resources/ReportResourceTest.php`

**Interfaces:**
- **Produces:**
  - `User` uses `Laravel\Sanctum\HasApiTokens`.
  - `User::changeStatus(AccountStatus $status): bool`: after syncing the status from the database, delete all of the member's tokens whenever the synced status is not `Active`. This covers the guard-refused path as well: a banned member whose stale copy tries to suspend still loses their tokens.
  - `routes/api.php` contains only imports; the installer's sample `/user` route is removed.
  - In `config/sanctum.php`, `guard` is `[]` (token-only auth, no session fallback) and `expiration` stays `null`.
  - `AccountStatus::moderationDescription()`, Suspended case: `'The member is hidden from other members and signed out of the app until reactivated.'`
  - `UserFactory::unfinished()` no longer nulls `phone_verified_at`, because every real member has verified their phone.

- [ ] **Step 1:** Run the installer, then `php artisan migrate --no-interaction`. Add `apiPrefix: 'api/v1'`, edit `config/sanctum.php` as above, and remove the sample route.
- [ ] **Step 2: Failing tests.**
  - In `UserTest`:
    - `test_banning_revokes_all_api_tokens`: a member with 2 tokens, `changeStatus(Banned)`, then 0 tokens.
    - `test_suspending_revokes_all_api_tokens`: the same with `Suspended`.
    - `test_reactivating_keeps_tokens`: an active member with 1 token, `changeStatus(Active)`, still 1 token.
    - `test_refused_suspension_of_banned_member_still_revokes_tokens`: a banned member with a token; `changeStatus(Suspended)` returns `false` and leaves 0 tokens.
  - In `UserResourceTest`, `test_banning_from_member_page_revokes_tokens`: create the token first, then `Livewire::test(ViewUser::class, ['record' => $member->id])->callAction('ban')`, then 0 tokens.
  - In `ReportResourceTest`, `test_suspending_from_report_revokes_tokens`: the same via `callAction('suspendMember')` on `ViewReport`. Follow how the existing tests in that file fill `resolution_note`.
- [ ] **Step 3:** Run the tests; expect failures.
- [ ] **Step 4:** Implement. Update the `changeStatus` docblock.
- [ ] **Step 5:** Run `php artisan test --compact`; all green.
- [ ] **Step 6:**
  - In the README, add a short note that the API lives at `/api/v1` and uses Sanctum bearer tokens.
  - Run pint and commit `feat: install Sanctum and revoke member tokens on ban or suspension`.

### Task 2: Phone numbers and one-time codes (data layer)

**Files:**
- Create:
  - `config/otp.php`
  - `app/Rules/BhutanPhoneNumber.php` (`make:rule`)
  - `app/Enums/OtpVerification.php`
  - `app/Models/PhoneOtp.php`, with its migration and factory (`make:model PhoneOtp -mf`)
- Modify: `routes/console.php`
- Test:
  - `tests/Unit/Rules/BhutanPhoneNumberTest.php`
  - `tests/Feature/Models/PhoneOtpTest.php`

**Interfaces:**
- **Produces:**
  - **`config('otp')` keys:**
    - `length` 6
    - `ttl_minutes` 5
    - `max_attempts` 5
    - `resend_cooldown_seconds` 60
    - `mobile_prefixes` `['16','17','77']`
    - `requests_per_phone_per_hour` 5
    - `requests_per_ip_per_hour` 100
    - `verifies_per_phone_per_minute` 10
    - `verifies_per_ip_per_minute` 60
    - `sms_driver` `env('OTP_SMS_DRIVER', 'log')`
  - **`BhutanPhoneNumber implements ValidationRule`**, with `public static function normalize(mixed $input): ?string`:
    - Return null for anything that is not a non-empty string.
    - Strip spaces, `-`, `(`, `)` and `.`.
    - Remove one leading `+975`, `00975` or `975`, but only when more than 8 digits would otherwise remain.
    - The rest must be exactly 8 digits starting with a configured prefix. Return `'+975'.$rest`, otherwise null.
    - `validate()` fails with "Enter a valid Bhutan mobile number." unless the value is already a string in normalized form. Requests normalize in `prepareForValidation` first.
  - **`enum OtpVerification: string`** with cases `Verified = 'verified'`, `Invalid = 'invalid'` and `TooManyAttempts = 'too_many_attempts'`.
  - **`phone_otps` table:**
    - `id`
    - `phone`: string, **unique**
    - `code_hash`: string
    - `attempts`: unsignedTinyInteger, default 0
    - `expires_at`: timestamp
    - `consumed_at`: nullable timestamp
    - timestamps
    - No FK to users, because the member may not exist yet.
  - **`PhoneOtp` model:**
    - Setup:
      - `use MassPrunable`.
      - Casts: `expires_at` and `consumed_at` as datetime, `attempts` as integer.
      - `code_hash` hidden; fillable `phone`, `code_hash` and `expires_at`.
    - `static hashCode(string $phone, string $code): string` returns the HMAC above.
    - `static issue(string $phone): ?string`:
      - In a transaction, delete the phone's row and insert a new one with `expires_at = now() + ttl`.
      - Return the plain code: `random_int`, zero-padded to `length`.
      - If the insert hits the unique constraint because of a concurrent issue, catch `UniqueConstraintViolationException` and return `null`; callers treat that as the cooldown.
    - `static secondsUntilResend(string $phone): int` returns `max(0, (int) ceil($cooldown - $row->created_at->diffInSeconds(now())))`, or 0 when the phone has no row.
    - `static attempt(string $phone, string $code): OtpVerification`:
      - Load the phone's row; if there is none, or it is consumed or expired, return `Invalid`.
      - Increment `attempts` with a query scoped by `id`, `whereNull('consumed_at')`, `expires_at > now()` and `attempts < max`.
      - If 0 rows changed, re-read: return `TooManyAttempts` if the row still exists with `attempts >= max`, otherwise `Invalid`.
      - If `hash_equals` fails, return `Invalid`.
      - On a match, run `update(['consumed_at' => now()])` guarded by `id` and `whereNull('consumed_at')`. Return `Invalid` if 0 rows changed, otherwise `Verified`.
    - `prunable()`: rows whose `expires_at` is more than a day old.
  - **`PhoneOtpFactory`:**
    - Defaults: phone `+97517` + 6 unique digits; `code_hash => PhoneOtp::hashCode($phone, '123456')` (compute it in `configure()`/`afterMaking`, or with a state closure that sees the phone); `expires_at => now()->addMinutes(5)`.
    - States: `expired()` and `consumed()`.
  - **`routes/console.php`:** `Schedule::command('model:prune', ['--model' => [PhoneOtp::class]])->daily();`

- [ ] **Step 1: Failing unit test** `BhutanPhoneNumberTest::test_normalize`, with a `#[DataProvider]`:
  - These give `'+97517123456'`: `'17123456'`, `'17 12 34 56'`, `'+97517123456'`, `'+975-17123456'`, `'0097517123456'`, `'97517123456'`.
  - `'77123456'` gives `'+97577123456'`, and `'16123456'` gives `'+97516123456'`.
  - These give `null`: `'02123456'`, `'1712345'`, `'171234567'`, `'+9191712345'`, `'abcdefgh'`, `''`, `null`, `['17123456']`, `17123456` (an int).
  - The unit test boots the app (it reads config), so put it under `tests/Feature/Rules/` if `tests/Unit` doesn't boot Laravel.
- [ ] **Step 2: Failing feature tests** in `PhoneOtpTest`:
  - `test_issue_returns_six_digit_code_and_stores_only_its_hash`: the row's `code_hash` is neither the code nor contains it.
  - `test_issue_replaces_previous_code_for_the_phone`: the old code gives `Invalid`, the new one `Verified`, and there is 1 row.
  - `test_correct_code_verifies_once`: a second `attempt` gives `Invalid`.
  - `test_expired_code_is_invalid`: `travel(5)->minutes(); travel(1)->seconds();`.
  - `test_code_is_refused_after_max_attempts_even_when_correct`: 5 wrong attempts give `Invalid` each time; then the correct code gives `TooManyAttempts`.
  - `test_code_for_another_phone_is_invalid`.
  - `test_seconds_until_resend_counts_down_cooldown`: `freezeSecond()`; 0 before issue, exactly 60 right after, 1 after `travel(59)->seconds()`, 0 after one more second.
  - `test_prunes_codes_expired_over_a_day_ago`: a code that expired 2 days ago is pruned and one that expired 1 hour ago is kept, via `$this->artisan('model:prune', ['--model' => [PhoneOtp::class]])`.
- [ ] **Step 3:** Run the tests; expect failures.
- [ ] **Step 4:** Implement.
- [ ] **Step 5:** Run both files, then the full suite; all PASS.
- [ ] **Step 6:** Run pint and commit `feat: phone normalization and hashed one-time codes`.

### Task 3: Request a code (`POST /api/v1/auth/otp/request`)

**Files:**
- Create:
  - `app/Notifications/OneTimeCode.php` (`make:notification`)
  - `app/Notifications/Channels/SmsChannel.php`
  - `app/Http/Requests/Api/V1/RequestOtpRequest.php`
  - `app/Http/Controllers/Api/V1/Auth/RequestOtpController.php` (invokable)
- Modify:
  - `routes/api.php`
  - `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/Api/Auth/RequestOtpTest.php`, `tests/Feature/Notifications/SmsChannelTest.php`

**Interfaces:**
- **Consumes:** `BhutanPhoneNumber`, `PhoneOtp::issue` and `PhoneOtp::secondsUntilResend` from Task 2, and `config('otp')`.
- **Produces:**
  - **`OneTimeCode extends Notification`:**
    - Constructor: `public function __construct(public readonly string $code)`.
    - `via()` returns `[SmsChannel::class]`.
    - `toSms(object $notifiable): string` returns `"Your AroGaro code is {code}. It expires in 5 minutes."`, with the minutes taken from config.
    - Not queued.
  - **`SmsChannel::send(object $notifiable, Notification $notification): void`:**
    - Get the phone with `$notifiable->routeNotificationFor('sms', $notification)`.
    - If `config('otp.sms_driver') === 'log'`, first check the environment: in `production`, throw a `RuntimeException`: "No SMS provider is configured; refusing to log sign-in codes in production." Otherwise, call `Log::info('SMS', ['to' => $phone, 'message' => …])`.
    - Any other driver value throws "Unknown SMS driver".
    - This class is the single place to change when an SMS provider is chosen.
  - **Route:** `POST auth/otp/request`, named `auth.otp.request`, with middleware `throttle:otp-request`.
  - **`RequestOtpRequest`:**
    - `prepareForValidation` replaces `phone` with the normalized value when `normalize()` returns one, and leaves the raw value otherwise.
    - Rules: `phone` is `required` and `new BhutanPhoneNumber`.
  - **Controller:**
    - If `secondsUntilResend > 0`, respond 429 with JSON `{message: "Please wait before requesting another code.", resend_in: N}` and a `Retry-After: N` header.
    - Otherwise call `issue`. If it returns `null`, respond with the same 429, using the full cooldown as N.
    - Otherwise, send the code with `Notification::route('sms', $phone)->notify(new OneTimeCode($code))` and respond **202** with `{message: "Code sent.", expires_in: 300, resend_in: 60}`, the numbers taken from config.
    - Give the same response whether or not a member exists, and whether or not they are banned.
  - **Rate limiters:**
    - `otp-request`: `[Limit::perHour(n)->by('phone:'.$phone), Limit::perHour(m)->by('ip:'.$request->ip())]`, where `$phone = BhutanPhoneNumber::normalize($request->input('phone'))`. Only the IP limit applies when `$phone` is null.
    - `otp-verify`: the same shape, per minute.
    - Requests refused by the cooldown still count toward the hourly quota. That is intended: it is the abuse budget.

- [ ] **Step 1: Failing tests** in `RequestOtpTest`:
  - `test_sends_code_to_normalized_phone`:
    - `freezeSecond(); Notification::fake();`, then post `phone: '17 12 34 56'`.
    - Expect 202 with the exact JSON, and `Notification::assertSentOnDemand(OneTimeCode::class, fn ($n, $channels, $notifiable) => $notifiable->routes['sms'] === '+97517123456')`.
    - There is 1 `phone_otps` row for `+97517123456`.
  - `test_sent_code_verifies`: capture `$n->code`; `PhoneOtp::attempt` gives `Verified`.
  - `test_rejects_invalid_phone`: `'02123456'` gives 422 with a `phone` error, and nothing is sent.
  - `test_non_string_phone_returns_422`: `phone: ['17123456']` gives 422, not 500.
  - `test_second_request_within_cooldown_is_refused`:
    - `freezeSecond()`.
    - The second post gives 429 with `resend_in` 60 and a `Retry-After: 60` header.
    - Only 1 notification is sent.
  - `test_request_allowed_again_after_cooldown`: after `travel(61)->seconds()`, the request gives 202.
  - `test_banned_member_still_receives_code`.
  - `test_sixth_request_in_an_hour_is_throttled`: `travel(61)->seconds()` between requests; the 6th gives 429 with `assertJsonMissingPath('resend_in')`.
- [ ] **Step 2: Failing tests** in `SmsChannelTest`. Each calls `(new SmsChannel)->send((new AnonymousNotifiable)->route('sms', '+97517123456'), new OneTimeCode('123456'))` directly, without `Notification::fake()`:
  - `test_log_driver_logs_the_message`: use `Log::spy()`, then assert `info` was called with `'SMS'` and the context `['to' => '+97517123456', 'message' => 'Your AroGaro code is 123456. It expires in 5 minutes.']`.
  - `test_log_driver_refuses_in_production`: `app()->detectEnvironment(fn () => 'production')`, then `expectException(RuntimeException::class)`.
- [ ] **Step 3:** Run the tests; expect failures.
- [ ] **Step 4:** Implement.
- [ ] **Step 5:** Run the files, then the full suite.
- [ ] **Step 6:** Run pint and commit `feat: request a sign-in code by SMS`.

### Task 4: Verify, me, logout, and the active-member gate

**Files:**
- Create:
  - `app/Http/Requests/Api/V1/VerifyOtpRequest.php`
  - `app/Http/Controllers/Api/V1/Auth/VerifyOtpController.php`
  - `app/Http/Controllers/Api/V1/Auth/LogoutController.php`
  - `app/Http/Controllers/Api/V1/MeController.php` (`show` only; step 4 adds `update`)
  - `app/Http/Resources/UserResource.php` (`make:resource`)
  - `app/Http/Middleware/EnsureMemberIsActive.php`
  - `app/Http/Middleware/RecordMemberActivity.php`
- Modify:
  - `routes/api.php`
  - `app/Enums/AccountStatus.php`
  - `README.md`
  - `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md`: mark roadmap step 3 as done, in one line.
- Test:
  - `tests/Feature/Api/Auth/VerifyOtpTest.php`
  - `tests/Feature/Api/Auth/LogoutTest.php`
  - `tests/Feature/Api/MeTest.php`

**Interfaces:**
- **Consumes:** `PhoneOtp::attempt`, `OtpVerification` and `BhutanPhoneNumber::normalize` from Task 2, and `HasApiTokens` from Task 1.
- **Produces:**
  - **`AccountStatus::signInRefusal(): ?string`:**
    - Banned: `"This account has been banned."`
    - Suspended: `"This account is suspended."`
    - Active: `null`.
  - **Routes:**
    - `POST auth/otp/verify`, named `auth.otp.verify`, with `throttle:otp-verify`.
    - A group with `middleware(['auth:sanctum', EnsureMemberIsActive::class, RecordMemberActivity::class, 'throttle:60,1'])` containing:
      - `GET me`, named `me.show`;
      - `POST auth/logout`, named `auth.logout`.
  - **`VerifyOtpRequest`:**
    - Normalizes `phone` the same way `RequestOtpRequest` does.
    - Rules:
      - `phone` as before;
      - `code`: `required`, `string`, `'digits:'.config('otp.length')`;
      - `device_name`: `nullable`, `string`, `max:255`.
  - **Verify outcomes:**
    - `Invalid`: 422 with `errors.code = ["The code is invalid or has expired."]`.
    - `TooManyAttempts`: 422 with `errors.code = ["Too many incorrect attempts. Request a new code."]`.
    - `Verified`:
      - Find the member by phone. If there is none, create one with `forceFill(['phone' => …, 'phone_verified_at' => now()])->save()`. On `UniqueConstraintViolationException`, re-read by phone.
      - Set `phone_verified_at` if it is null.
      - A non-active member gets **403** with `{message: signInRefusal(), status: <value>}` and no token.
      - Otherwise respond **200** with `{token, token_type: "Bearer", new_member: bool, user: UserResource}`, where `token = createToken($device_name ?? 'mobile')->plainTextToken`.
  - **`UserResource`** fields: `id`, `phone`, `first_name`, `middle_name`, `last_name`, `status` (the enum value), `onboarded` (bool) and `verified` (bool). Step 4 extends it.
  - **`EnsureMemberIsActive`:** if the member's status is not `Active`, delete `currentAccessToken()` and return the same 403 body as verify.
  - **`RecordMemberActivity`:**
    - One SQL statement: `User::query()->toBase()->where('id', $id)->where(fn ($q) => $q->whereNull('last_active_at')->orWhere('last_active_at', '<', now()->subMinutes(5)))->update(['last_active_at' => now()])`.
    - The condition is in SQL, so a cached user model can't cause extra writes, and `updated_at` is untouched.
  - **`GET me`** returns a `UserResource` of the current member.
  - **`POST auth/logout`** deletes `currentAccessToken()` and returns **204**.

- [ ] **Step 1: Failing tests.** Create codes with `PhoneOtp::issue('+97517123456')` directly.
  - In `VerifyOtpTest`:
    - `test_new_phone_creates_unfinished_member_and_returns_token`:
      - 200, `new_member` true and `user.onboarded` false.
      - The member has `phone_verified_at`.
      - After `forgetGuards()`, `getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])` gives 200.
    - `test_existing_member_signs_in_without_duplicate`: `new_member` is false and `User::count()` is unchanged.
    - `test_verify_with_differently_formatted_phone_signs_into_same_member`: issue for `+97517123456`, then verify with `'0097517123456'`.
    - `test_wrong_code_returns_422_on_code`.
    - `test_sixth_attempt_reports_too_many_attempts`: the 6th returns the too-many message.
    - `test_banned_member_is_refused_without_token` and `test_suspended_member_is_refused_without_token`: 403 with the exact message and status, and 0 rows in `personal_access_tokens`.
    - `test_device_name_names_the_token`.
    - `test_verify_is_throttled_per_phone`: 11 requests in one minute for one phone; the 11th gives 429.
  - In `MeTest`:
    - `test_requires_token`: 401 JSON.
    - `test_returns_current_member`.
    - `test_token_of_suspended_member_is_refused_and_revoked`:
      - Set the status with `forceFill(['status' => AccountStatus::Suspended])->save()`, so `changeStatus`'s revocation is bypassed.
      - Expect 403 with the exact body, and the token row deleted.
    - `test_records_last_active_at_at_most_every_five_minutes`:
      - Use `travelTo` and `forgetGuards()` between calls.
      - The first call sets `last_active_at`; a call 2 minutes later leaves it; a call 6 minutes later moves it.
      - `updated_at` doesn't change throughout.
  - In `LogoutTest`, `test_logout_revokes_only_the_current_token`:
    - With two tokens, logging out with one gives 204.
    - After `forgetGuards()`, that token gets 401 on `GET me`, and the other still gets 200.
- [ ] **Step 2:** Run the tests; expect failures.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the files, then the full suite.
- [ ] **Step 5:** In the README, add an "API (v1)" section covering:
  - the four routes and the bearer header;
  - that v1 is +975 phone only;
  - that codes are written to the log (`php artisan pail`) and refused in production until an SMS provider is chosen (`OTP_SMS_DRIVER`);
  - that only the cooldown 429 has `resend_in`;
  - that per-IP limits need `trustProxies` set once the deployment is known;
  - that `php artisan schedule:run` must run every minute (in production) for code pruning.

  Then mark roadmap step 3 as done in the step 1–2 plan.
- [ ] **Step 6:** Run pint and commit `feat: verify sign-in codes, member session endpoints and active-member gate`.

---

## Roadmap after this plan

Steps 4–8 are unchanged from `2026-11-30-mvp-data-and-staff-panel.md`. Step 4 extends `UserResource` and `MeController` (it adds `PUT /me`). Tokens are never pruned: each sign-in adds one. That's acceptable for the MVP; revisit with token expiry later.
