# AroGaro MVP: Data Model + Staff Panel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the MVP's database and Eloquent models (step 1) and the Filament staff panel for moderation, reports, bans and match weights (step 2).

**Architecture:** `users` holds app **members** (phone sign-in, no password). Staff are separate `admins` records on their own `admin` session guard, and only admins can reach `/admin`. Match weights default from `config/matching.php` and are overridden by a row in `settings`, which staff edit from the panel. The matching algorithm and the mobile API are out of scope here; see "Roadmap after this plan".

**Tech Stack:** PHP 8.5, Laravel 13.44, Filament 5.12, PHPUnit 12, SQLite (local and tests).

**Spec:** `../docs/mvp-matchmaking.md` (from `backend/`). Screen and profile details: `../docs/project-overview.md` §4.

## Global Constraints

- No new Composer or npm dependencies. Sanctum arrives with the sign-in step, not this plan.
- Every Artisan generator is run with `--no-interaction`. Tests are created with `php artisan make:test --phpunit <Name>` (add `--unit` for pure logic), use the `test_` prefix, extend `Tests\TestCase` and use `RefreshDatabase`.
- Enum-backed columns are `string` columns cast to the PHP enums in `app/Enums/`; there are no DB enum types. Hard-filter columns must be portable SQL (the production DB is MySQL or Postgres, not decided yet).
- Filament: generate with `php artisan make:filament-resource` and keep its layout: `app/Filament/Resources/<Plural>/{<Model>Resource.php, Pages/, Schemas/, Tables/}`. Panel tests call `$this->actingAs($admin, 'admin')` and then `Livewire::test(PageClass::class, [...])`.
- Phone numbers are stored in E.164 with Bhutan's code: `+975` followed by 8 digits (e.g. `+97517123456`).
- Default dzongkhag preference: **Thimphu**. Dzongkhags: the 20 in the spec (`App\Enums\Dzongkhag`).
- Default weights: purpose 30, interests 25, language 15, dzongkhag 15, age 10, qualification 5 (sum 100).
- Run `vendor/bin/pint --dirty --format agent` before every commit. Commit messages end with the session's Co-Authored-By/Claude-Session lines.
- Work on branch `feature/mvp-data-and-staff-panel`, never `main`.

## Review Focus

1. **Member mid-sign-up** (phone only: no name, birthday, gender or photos). Every panel list and view must render without errors. Covered in Task 5 by `test_list_renders_member_who_has_not_finished_sign_up`, and for the photo queue and the reports list by tests showing the member's phone.
2. **Status changes must stick.** Banning, suspending or reactivating from the member page or from a report must persist, and a banned member must drop out of `User::discoverable()`. Covered in Tasks 1, 5 and 7.
3. **Weights that don't add up to 100**, or negative or non-integer values, are rejected with a visible error and nothing is saved. Covered in Task 8.
4. **Rejecting a photo with no reason** is refused, since the member will later be told why. Covered in Task 6.
5. **Resolving a report that is already resolved** (two staff, or a double click) must not overwrite the first decision. `Report::resolve()` throws, and the panel hides the actions. Covered in Tasks 3 and 7.

---

## Already on disk (uncommitted, from this session)

Task 1 commits this work; don't rewrite it without cause:
- `app/Enums/*`: Gender (with `interestColumn(): string`), Dzongkhag, Purpose, Qualification (with `level(): int`, 1–5), Language, ZodiacSign (with `static fromBirthday(CarbonInterface): self`), AccountStatus, SwipeAction, ReportReason, ReportStatus, PhotoStatus. All implement Filament `HasLabel`; the three status enums also implement `HasColor`.
- Migrations: rewritten `users`, plus `admins`, `interests`, `interest_user`, `photos`, `swipes`, `matches`, `blocks`, `reports`, `settings` (`database/migrations/2026_11_30_*`).
- `config/matching.php` (`weights`, `boosts`, `minimum_age`, `default_dzongkhags`); `config/auth.php` with the `admin` guard and `admins` provider (model `App\Models\Admin`).
- `app/Models/User.php`, finished. It has relations `photos`, `interests`, `swipesGiven`, `swipesReceived`, `blocksGiven`, `blocksReceived`, `reportsFiled` and `reportsAgainst`. The scope is `discoverable()`; the accessors are `name`, `age` and `zodiacSign`. Methods: `interestedInGenders(): list<Gender>`, `isVerified()`, `isOnboarded()`, `markVerified()`, `revokeVerification()`, `changeStatus(AccountStatus)`. `status`, `verified_at`, `onboarded_at`, `phone`, `phone_verified_at` and `last_active_at` are deliberately **not** fillable.
- Stub models and factories generated for Admin, Interest, Photo, Swipe, UserMatch, Block, Report, Setting.

---

### Task 1: Member model, enums and UserFactory

**Files:**
- Modify: `database/factories/UserFactory.php` (rewrite for the member schema)
- Test: `tests/Feature/Models/UserTest.php`, `tests/Unit/Enums/ZodiacSignTest.php`

**Interfaces:**
- Produces: `UserFactory` with default state = a fully onboarded, active member. The default has `phone` (`+97517` + 6 random digits, unique), first and last name, `birthday` (age 20–40), random `gender`, `interested_in_*` with at least one true, random `home_dzongkhag`, `purpose`, `qualification`, 1–3 `languages`, `bio`, `onboarded_at = now()`. States: `unfinished()` (only `phone` set; every *profile* field null; `onboarded_at` null; preference fields `preferred_*` are left to the model/DB defaults, not nulled), `verified()`, `banned()`, `suspended()`, `aged(int $years)`, `livesIn(Dzongkhag $d)`, `gender(Gender $g)`, `interestedIn(Gender ...$genders)` (sets those columns true and the others false).

- [ ] **Step 1:** Create the branch: `git switch -c feature/mvp-data-and-staff-panel`.
- [ ] **Step 2: Write failing tests** in `UserTest`:
  - `test_new_member_defaults_to_active_and_thimphu_preference`: `User::factory()->unfinished()->create()->fresh()` gives `status === AccountStatus::Active` and `preferred_dzongkhags->all() === [Dzongkhag::Thimphu]`.
  - `test_mass_assignment_ignores_moderation_fields`: `$user->fill(['status' => 'banned', 'verified_at' => now(), 'onboarded_at' => now(), 'phone' => '+97577000000'])` changes none of those attributes.
  - `test_discoverable_excludes_banned_suspended_and_unfinished_members`: create one each of default, `banned()`, `suspended()`, `unfinished()`; `User::discoverable()->pluck('id')` contains only the default one.
  - `test_interested_in_genders_lists_only_flagged_genders`: `interestedIn(Gender::Woman, Gender::Nonbinary)` gives `[Gender::Woman, Gender::Nonbinary]`.
  - `test_age_and_zodiac_come_from_birthday`: `travelTo('2026-11-30')`, birthday `1998-08-01`, so `age === 28` and `zodiacSign === ZodiacSign::Leo`.
- [ ] **Step 3: Write the failing unit test** `ZodiacSignTest::test_maps_cusp_dates_to_correct_sign` with a `#[DataProvider]` keyed by date: `03-20`→Pisces, `03-21`→Aries, `12-21`→Sagittarius, `12-22`→Capricorn, `01-19`→Capricorn, `01-20`→Aquarius, `02-29` (2000)→Pisces.
- [ ] **Step 4:** Run `php artisan test --compact tests/Feature/Models/UserTest.php tests/Unit/Enums/ZodiacSignTest.php`. Expect failures (the factory still has `name`/`email`/`password`).
- [ ] **Step 5:** Rewrite `UserFactory` per Interfaces. Also remove the unused `minimum_age` and `default_dzongkhags` keys from `config/matching.php` (the migration and `User::$attributes` own those defaults). Keep the existing `HasFactory` generic docblock style.
- [ ] **Step 6:** Run the same command. Expect PASS. Delete `tests/Feature/ExampleTest.php` only if it fails because of the panel changes; otherwise leave it.
- [ ] **Step 7:** Run pint, then commit all of the "Already on disk" files plus these: `feat: member data model, enums and matching config`.

### Task 2: Admin, Setting and Interest models

**Files:**
- Modify: `app/Models/Admin.php`, `app/Models/Setting.php`, `app/Models/Interest.php` and their factories
- Test: `tests/Feature/Models/SettingTest.php`, `tests/Feature/Models/AdminTest.php`

**Interfaces:**
- Produces:
  - `Admin extends Illuminate\Foundation\Auth\User implements Filament\Models\Contracts\FilamentUser`. Fillable: `name`, `email`, `password`. Hidden: `password`, `remember_token`. Casts: `password => hashed`. `canAccessPanel(Panel $panel): bool` returns `$panel->getId() === 'admin'`. `AdminFactory` default: name, unique safe email, `password => 'password'`.
  - `Setting`: fillable `key`, `value`; cast `value => 'json'`. Static methods: `read(string $key, mixed $default = null): mixed`, `write(string $key, mixed $value): void` (upsert by key), `forget(string $key): void`, and `matchWeights(): array<string, int>`. `matchWeights()` returns `config('matching.weights')` overlaid with `read('match_weights', [])`, keeps only the six config keys, and casts values to int. The constant `Setting::MATCH_WEIGHTS = 'match_weights'`.
  - `Interest`: fillable `name`; `users(): BelongsToMany<User>`; factory with a unique `fake()->word()` name.

- [ ] **Step 1: Write failing tests.** In `SettingTest`:
  - `test_match_weights_fall_back_to_config_defaults`: with no row, the result is `['purpose' => 30, 'interests' => 25, 'language' => 15, 'dzongkhag' => 15, 'age' => 10, 'qualification' => 5]`.
  - `test_match_weights_prefer_stored_override_and_ignore_unknown_keys`: `write('match_weights', ['purpose' => 40, 'interests' => 15, 'bogus' => 9])` gives purpose 40, interests 15, the rest at their defaults, and no `bogus` key.
  - `test_write_updates_existing_key_instead_of_duplicating`: writing twice leaves 1 row.

  In `AdminTest`, `test_admin_can_access_admin_panel_only`: `canAccessPanel(Filament::getPanel('admin'))` is true.
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement per Interfaces.
- [ ] **Step 4:** Run them. Expect PASS. Run pint, then commit `feat: admin, setting and interest models`.

### Task 3: Member interaction and moderation models

**Files:**
- Modify: `app/Models/{Photo,Swipe,UserMatch,Block,Report}.php` and their factories
- Test: `tests/Feature/Models/UserMatchTest.php`, `tests/Feature/Models/PhotoTest.php`, `tests/Feature/Models/ReportTest.php`

**Interfaces:**
- Consumes: `User`, `Admin` (Task 2).
- Produces:
  - `Photo`: fillable `path`, `position`. Casts `status => PhotoStatus`, `reviewed_at => datetime`. Relations `user(): BelongsTo<User>`, `reviewer(): BelongsTo<Admin>` (`reviewed_by`). Scope `#[Scope] pending()`. Accessor `url`: returns `path` unchanged if it starts with `http`, otherwise `Storage::disk('public')->url(path)`. Methods `approve(Admin $admin): void` and `reject(Admin $admin, string $reason): void`; both set `status`, `reviewed_by` and `reviewed_at`, and `approve` clears `rejection_reason`. Factory default: `path => 'https://picsum.photos/seed/'.fake()->uuid().'/600/800'`, `status => pending`. States `approved()`, `rejected()`.
  - `Swipe`: fillable `target_id`, `action`. Cast `action => SwipeAction`. Relations `swiper()` and `target()` (`BelongsTo<User>`). Factory states `like()`, `pass()`.
  - `UserMatch`: `#[Table('matches')]`. Relations `userOne()`, `userTwo()`. `static between(User $a, User $b): self` does `firstOrCreate` with `user_one_id = min(ids)` and `user_two_id = max(ids)`. Scope `involving(User $user)`. `otherUser(User $user): User`. Factory: two new users with the ids ordered.
  - `Block`: fillable `blocker_id`, `blocked_id`; relations `blocker()` and `blocked()`.
  - `UserMatch` fillable: `user_one_id`, `user_two_id` (needed by `firstOrCreate`).
  - `User::primaryPhoto(): HasOne<Photo>` — the approved photo with the lowest `position` (`hasOne(Photo::class)->ofMany(['position' => 'min'], fn ($q) => $q->where('status', PhotoStatus::Approved))`). Add it to `app/Models/User.php`.
  - `Report`: fillable `reported_id`, `reason`, `details`. Casts `reason => ReportReason`, `status => ReportStatus`, `resolved_at => datetime`. Relations `reporter()`, `reported()` (`BelongsTo<User>`) and `resolver()` (`BelongsTo<Admin>`, `resolved_by`). Scope `open()`. `isOpen(): bool`. `resolve(Admin $admin, ReportStatus $outcome, ?string $note = null): void` throws `LogicException` if `$outcome === ReportStatus::Open`. It must be atomic: a single conditional update (`static::whereKey($this->id)->where('status', ReportStatus::Open)->update([...])`); if 0 rows are affected it throws `LogicException('Report already resolved.')`; on success it refreshes the model. It sets `status`, `resolved_by`, `resolved_at` and `resolution_note`. Factory default is open; state `dismissed()`.
  - Keep reports as evidence: modify the reports migration so `reporter_id` and `reported_id` are `nullable()` with `nullOnDelete()` instead of cascade; `reporter()`/`reported()` may return null.
  - `status`, `reviewed_by`, `reviewed_at`, `resolved_by` and `resolved_at` are not fillable. Set them with `forceFill`.

- [ ] **Step 1: Write failing tests.**
  - `UserMatchTest::test_between_stores_one_canonical_row_regardless_of_order`: `between($b, $a)` and then `between($a, $b)` (with `$a->id < $b->id`) give the same id, `user_one_id === $a->id`, and 1 row.
  - `UserMatchTest::test_involving_returns_matches_on_either_side`, and `test_other_user_returns_the_counterpart`.
  - `PhotoTest::test_approve_records_reviewer_and_time`: `travelTo` a fixed time, then assert `status`, `reviewed_by` and `reviewed_at`.
  - `PhotoTest::test_reject_stores_reason`.
  - `PhotoTest::test_member_photos_are_ordered_by_position`: create positions 2, 0, 1; `$user->photos->pluck('position')->all() === [0, 1, 2]`.
  - `ReportTest::test_resolve_closes_open_report`.
  - `ReportTest::test_resolve_refuses_already_resolved_report`: a `dismissed()` report, so `expectException(LogicException::class)`; reload and assert the original `resolved_by` is unchanged.
  - `ReportTest::test_resolve_refuses_stale_copy_resolved_elsewhere`: load the same open report twice; resolve copy A as admin 1; resolving stale copy B as admin 2 throws `LogicException` and the DB still shows admin 1 (Review Focus 5).
  - `ReportTest::test_report_survives_deleting_reported_member`: delete the reported user; the report row still exists with `reported_id` null.
  - `PhotoTest::test_primary_photo_is_lowest_position_approved_photo`: positions 0 (pending), 1 (approved), 2 (approved) → `primaryPhoto->position === 1`.
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement per Interfaces.
- [ ] **Step 4:** Run `php artisan test --compact tests/Feature/Models`. Expect PASS. Run pint, then commit `feat: photo, swipe, match, block and report models`.

### Task 4: Seed data and panel access

**Files:**
- Create: `database/seeders/InterestSeeder.php`, `database/seeders/DemoMemberSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`, `app/Providers/Filament/AdminPanelProvider.php`, `README.md`
- Test: `tests/Feature/Filament/PanelAccessTest.php`, `tests/Feature/DatabaseSeederTest.php`

**Interfaces:**
- Produces:
  - `InterestSeeder` (idempotent `firstOrCreate`): Gaming, Art, Music, Chess, Travel, Movies, Book, Acting, Sports, Language, Photography, Shopping, Painting, Others.
  - `DemoMemberSeeder` has no environment guard itself; `DatabaseSeeder` calls it (and creates the demo admin) **only when `app()->isLocal()`**. It creates 60 members spread across all 20 dzongkhags, at least 20 of them in Thimphu. Each has 1–4 photos (mixed statuses) and 2–5 interests. It also adds 5 `unfinished()` members, 3 `banned()`, some likes/passes, 5 matches via `UserMatch::between`, 4 blocks and 6 reports (4 open). An admin `admin@arogaro.test` / `password` is created by `DatabaseSeeder` only when local.
  - Panel: add `->authGuard('admin')` and `->brandName('AroGaro')`, keep `->login()`, primary `Color::Rose`, and remove `FilamentInfoWidget`.

- [ ] **Step 1: Write failing tests.** In `PanelAccessTest`:
  - `test_guest_is_redirected_to_panel_login`: `get('/admin')` redirects to `/admin/login`.
  - `test_member_session_cannot_reach_panel`: `actingAs(User::factory()->create())` (web guard), then `get('/admin')` redirects to `/admin/login`.
  - `test_admin_sees_dashboard`: `actingAs($admin, 'admin')`, then `get('/admin')->assertOk()`.

  In `DatabaseSeederTest`, `test_seeding_outside_local_creates_reference_data_only`: in the testing env, `seed()` gives 14 interests, 0 users and 0 admins. Add `tests/Feature/DemoMemberSeederTest.php::test_demo_seeder_creates_members_in_every_dzongkhag`: `seed([InterestSeeder::class, DemoMemberSeeder::class])` → 68 users, every `Dzongkhag` case present as a `home_dzongkhag` among onboarded members, ≥ 20 in Thimphu, 4 open reports.
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement. Then check that `php artisan make:filament-user --help` / its source resolves the model through the panel guard's provider, so it creates an `Admin`. If it doesn't, record it in the README and use `Admin::factory()` in tinker instead.
- [ ] **Step 4:** Run the tests (expect PASS), then `php artisan migrate:fresh --seed --no-interaction` locally (expect no errors).
- [ ] **Step 5:** Update the README "Local setup" section: staff are `admins`, and `migrate:fresh --seed` gives a demo admin. Run pint, then commit `feat: admin guard for staff panel and demo seed data`.

### Task 5: Members resource

**Files:**
- Create (via `php artisan make:filament-resource User --view --no-interaction`, then edit): `app/Filament/Resources/Users/**`, with `RelationManagers/PhotosRelationManager.php` and `RelationManagers/ReportsAgainstRelationManager.php`
- Test: `tests/Feature/Filament/Resources/UserResourceTest.php`

**Interfaces:**
- Consumes: `User` methods from Task 1; `User::primaryPhoto()`, `UserMatch::involving()`, `Report::open()`, `Photo` (Task 3). `PhotosTable::configure()` from Task 6 is **not** available yet, so the photos relation manager gets its own columns now and Task 6 makes it reuse the shared table.
- Produces: `UserResource` with navigation label "Members", model label "member", and a record title of `filled($record->name) ? $record->name : $record->phone` (`name` is an accessor returning `""` for unfinished members, so `??` does not work). `name` and `age` are accessors: search the `first_name`/`middle_name`/`last_name`/`phone` columns and sort age via `birthday` (reversed). Pages: list and view only (no create, no edit). Table columns: first approved photo (`ImageColumn`, nullable), name, phone (searchable), age, gender, home dzongkhag, status badge, verified icon, onboarded (bool), last active (since). Search by name parts and phone. Filters: status, gender, home dzongkhag, verified (ternary on `verified_at`), onboarded (ternary). The view infolist has Profile (incl. zodiac, languages, interests), Preferences (age range, dzongkhags, interested in) and Activity (likes given, likes received, matches via `UserMatch::involving`, open reports against). **Header actions on the View page** (not table row actions), each with confirmation and shown only when it applies: `verify`, `revokeVerification`, `suspend`, `ban`, `reactivate`. Test them with `Livewire::test(ViewUser::class, ['record' => $user->getRouteKey()])->callAction('ban')`. The photo column uses `primaryPhoto.url`. They call `markVerified()`, `revokeVerification()` and `changeStatus()`, and send a success notification.

- [ ] **Step 1: Write failing tests:**
  - `test_list_shows_members_and_searches_by_phone`
  - `test_list_renders_member_who_has_not_finished_sign_up` (Review Focus 1: an `unfinished()` member appears and the page is OK; the view page for them is OK too)
  - `test_status_filter_shows_only_banned_members`
  - `test_ban_action_bans_member` (assert `status === Banned` and that `User::discoverable()` no longer includes them)
  - `test_reactivate_action_restores_banned_member`
  - `test_verify_action_sets_verified_at`
  - `test_ban_action_is_hidden_for_already_banned_member` (`assertActionHidden`)
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Generate and implement per Interfaces. Remove the generated create and edit pages and the routes for them.
- [ ] **Step 4:** Run them. Expect PASS. Run pint, then commit `feat: members resource in staff panel`.

### Task 6: Photo review queue

**Files:**
- Create (via `php artisan make:filament-resource Photo --no-interaction`, then edit): `app/Filament/Resources/Photos/**`
- Modify: `app/Filament/Resources/Users/RelationManagers/PhotosRelationManager.php` to reuse `PhotosTable::configure($table)`
- Test: `tests/Feature/Filament/Resources/PhotoResourceTest.php`

**Interfaces:**
- Consumes: `Photo::approve()`, `Photo::reject()`, `Photo::pending()` (Task 3); the current admin via `auth('admin')->user()`.
- Produces: `PhotosTable::configure(Table $table, bool $forReviewQueue = true): Table`. When `$forReviewQueue` is false (members' Photos tab) the member column is hidden and the status filter has **no default**, so all of a member's photos show. Columns: large image (`url`), member name (linking to the member's view page), position, status badge, uploaded at, reviewer. `SelectFilter` on status with **default `pending`**. Record actions: `approve` (visible unless already approved), and `reject` (form with a required `rejection_reason` textarea, max 255; visible unless already rejected). Bulk action `approveSelected`. The resource is list-only, with navigation label "Photo review" and a navigation badge showing the pending count.

- [ ] **Step 1: Write failing tests:**
  - `test_queue_shows_pending_photos_by_default` (an approved photo is not visible)
  - `test_approve_action_marks_photo_approved_by_current_admin`
  - `test_reject_action_requires_reason` (`callAction(... data: ['rejection_reason' => ''])` then `assertHasFormErrors(['rejection_reason' => 'required'])`, and the status stays pending) — Review Focus 4
  - `test_reject_action_stores_reason`
  - `test_bulk_approve_approves_all_selected`
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement. Delete the generated create/edit pages and their routes. Point the members' photos relation manager at `PhotosTable::configure($table, forReviewQueue: false)`. Approve/reject are **table row actions**: test with `TestAction::make('approve')->table($photo)`.
- [ ] **Step 4:** Run this test plus `UserResourceTest`. Expect PASS. Run pint, then commit `feat: photo review queue`.

### Task 7: Reports review

**Files:**
- Create (via `php artisan make:filament-resource Report --view --no-interaction`, then edit): `app/Filament/Resources/Reports/**`
- Test: `tests/Feature/Filament/Resources/ReportResourceTest.php`

**Interfaces:**
- Consumes: `Report::resolve()`, `Report::open()`, `User::changeStatus()`.
- Produces: a list and view resource with no create or edit, a navigation badge showing the open count, and a status filter that **defaults to `open`**. Columns: reported member (linking to the member's view page), reporter, reason, created, status badge, and total reports against that member (count). The view shows details, both members and the resolution. Actions, visible only while `isOpen()` and each taking an optional `resolution_note` textarea:
  - `dismiss`: `resolve(..., Dismissed)`.
  - `suspendMember`: suspends the reported member, then `resolve(..., Actioned)`.
  - `banMember`: bans the reported member, then `resolve(..., Actioned)`.

  Each runs in a `DB::transaction`, resolving the report **first** (so a lost race changes nothing), then changing member status. They are **header actions on the View page**. A `LogicException` from `resolve()` is caught and shown as a danger notification ("This report was already resolved"), not a 500. Action visibility is locked to whether the report was open when the page loaded (`$wasOpenWhenShown`), so a click from a stale tab still runs and gets that danger notification instead of being dropped.

- [ ] **Step 1: Write failing tests:**
  - `test_list_shows_open_reports_by_default`
  - `test_dismiss_closes_report_without_touching_member`
  - `test_ban_member_bans_reported_member_and_actions_report` (both rows asserted)
  - `test_actions_are_hidden_on_resolved_report` — Review Focus 5
  - `test_ban_on_report_resolved_elsewhere_changes_nothing`: mount the view page, resolve the report in the DB as another admin, call `banMember` → member status unchanged, danger notification (`assertNotified`)
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run them. Expect PASS. Run pint, then commit `feat: reports review with dismiss, suspend and ban`.

### Task 8: Match weights page

**Files:**
- Create (via `php artisan make:filament-page MatchWeights --no-interaction`, then edit): `app/Filament/Pages/MatchWeights.php` and its view, if Filament 5 still generates one (prefer a schema-only page if the generator allows it)
- Test: `tests/Feature/Filament/Pages/MatchWeightsTest.php`

**Interfaces:**
- Consumes: `Setting::matchWeights()`, `Setting::write()`, `Setting::forget()`, `Setting::MATCH_WEIGHTS`.
- Produces: a page under the navigation group "Matching". Its form has six required integer `TextInput`s, each `minValue(0)` and `maxValue(100)`, keyed `purpose`, `interests`, `language`, `dzongkhag`, `age` and `qualification`, with helper text taken from the spec's "Rule" column. A live "Total" `TextEntry` with `->state(...)` shows the sum (`Placeholder` is deprecated in Filament 5). `make:filament-page` generates a Blade view; keep it minimal. `save()` validates the form, then calls `Setting::writeMatchWeights()`, which holds the per-weight rule (whole number, 0 to 100) and the sum rule (`"Weights must add up to 100 (currently {n})."`) and throws with plain keys; the page maps the sum error onto `data.purpose`. Nothing is saved on error. Otherwise it writes `Setting::MATCH_WEIGHTS` and notifies "Match weights saved". A header action `resetToDefaults` (with confirmation) calls `forget()` and refills the form.

- [ ] **Step 1: Write failing tests:**
  - `test_form_is_filled_with_current_weights`
  - `test_save_persists_weights_that_total_100`
  - `test_save_rejects_weights_not_totalling_100` (purpose 50 with the rest at their defaults: error, and `Setting::matchWeights()` unchanged) — Review Focus 3
  - `test_save_rejects_negative_weight`
  - `test_reset_restores_config_defaults`
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run them. Expect PASS. Run pint, then commit `feat: editable match weights page`.

### Task 9: Interests management and dashboard stats

**Files:**
- Create: `php artisan make:filament-resource Interest --simple --no-interaction` and `php artisan make:filament-widget StatsOverview --stats-overview --panel=admin --no-interaction`
- Test: `tests/Feature/Filament/Resources/InterestResourceTest.php`, `tests/Feature/Filament/Widgets/StatsOverviewTest.php`

**Interfaces:**
- Produces:
  - An Interest simple resource, with `name` required, unique (ignoring the current record) and max 50. The table shows name and a members count (`counts('users')`).
  - `StatsOverview` with these stats: Members (onboarded, active), New this week, Matches, Open reports, Photos to review. It is registered on the dashboard.

- [ ] **Step 1: Write failing tests:**
  - `test_staff_can_create_interest`
  - `test_duplicate_interest_name_is_rejected`
  - `test_stats_show_open_reports_and_pending_photos` (`assertSee` the counts for a seeded fixture of 2 open reports and 3 pending photos)
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run them. Expect PASS.
- [ ] **Step 5: Final verification:** `php artisan test --compact` (all green), `vendor/bin/pint --dirty --format agent`, `php artisan migrate:fresh --seed --no-interaction`. Then load `/admin` in a browser as `admin@arogaro.test` and click through Members, Photo review, Reports, Match weights and Interests. Commit `feat: interests management and dashboard stats`.

---

## Roadmap after this plan (outline only; each gets its own plan)

3. **Sign-in API.** (Done: see `2026-12-01-sign-in-api.md`.) Install Sanctum (needs dependency approval). Add a `phone_otps` table and an `OtpSender` interface with a log driver until an SMS provider is chosen. Routes `POST /auth/otp/request` and `/auth/otp/verify` (throttled, with hashed codes, 5-minute expiry and max attempts). Banned or suspended members are refused, and banning revokes their tokens: hook into `User::changeStatus`.
4. **Profile & preferences API.** (Done: see `2026-12-01-profile-api.md`.) `GET/PUT /me`, `GET/PUT /me/preferences` (age min 18 and min ≤ max, at least one dzongkhag), `POST /me/photos` (image validation, public disk, max 6). Define the rule that sets `onboarded_at`.
5. **Matching.** (Done: see `2026-12-01-discover-api.md`.) A `DiscoverQuery` with the spec's Stage 1 hard filters as SQL (both-way gender via the `interested_in_*` columns, both-way age via birthday date ranges, dzongkhag, unswiped, not blocked either way, `discoverable()`). A `MatchScorer` for Stage 2, using `Setting::matchWeights()` and the boosts from `config('matching.boosts')`, capped at 100. `GET /discover` paginated. The deck must require an approved photo (onboarding only needs a pending one); use a separate public profile resource.
6. **Swipes & matches.** (Done: see `2026-12-01-swipes-matches.md`.) `POST /swipes` (idempotent per pair; a mutual like creates `UserMatch::between` inside a transaction and the response says `matched: true`), and `GET /matches`.
7. **Safety API.** (Done: see `2026-12-01-safety-api.md`.) `POST /blocks` (also hides from matches) and `POST /reports`. Write blocks and reports in `DB::transaction(fn, 3)`: their foreign-key share locks can deadlock against the member-row locks swipes take. Validate the target as an existing other member, not with `inDeckOf` (a matched member is no longer in the deck). Don't delete matches or swipes; `UserMatch::visibleTo` already hides a match across a block. Reports must accept members the reporter can no longer see (blocked, hidden match).
8. **Open decisions to settle before launch:** production DB, file storage (S3?), SMS provider, and confirming the report reasons.
