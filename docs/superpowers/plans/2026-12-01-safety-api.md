# AroGaro MVP Step 7: Safety API (Blocks and Reports) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Members can block another member (`POST /api/v1/blocks`) and report another member (`POST /api/v1/reports`). Reports land in the existing staff review queue.

**Architecture:**
- **Blocking:** `User::block(User $member)` creates the block idempotently. It does nothing else. The deck (`inDeckOf`), swipe eligibility and `UserMatch::visibleTo` already treat a block either way as "hidden", so matches and swipes are kept, not deleted.
- **Reporting:** `User::report(User $member, ReportReason $reason, ?string $details, bool $alsoBlock)` files a report, or returns the reporter's still-open report on that member. When the app's "Report and block" option is used, it blocks in the same transaction.
- **Staff side:** the Filament reports resource (step 2) already lists open reports.

**Tech Stack:** PHP 8.5, Laravel 13.44, Sanctum 4, PHPUnit 12, SQLite locally; production MySQL or Postgres.

**Spec:** `../docs/mvp-matchmaking.md` (from `backend/`):
- In scope 7: "Safety: block and report, plus an admin screen to review reports".
- API row: `POST /blocks`, `/reports` ("Safety").

Roadmap step 7 in `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md`:
- write blocks and reports in `DB::transaction(fn, 3)`;
- validate the target as an existing other member, not with `inDeckOf`;
- don't delete matches or swipes;
- reports must accept members the reporter can no longer see.

## Rulings taken in this plan

- **The target** of both endpoints is `member_id`. It must be an existing member other than yourself, whatever their status or visibility. Blocked, banned, hidden-match and out-of-deck members are all accepted, because you must be able to report someone who harassed you and then got hidden.
  - Yourself → 422 on `member_id`: "You can't block yourself." / "You can't report yourself."
  - An unknown id → 422: "This member doesn't exist."
- **Blocks are idempotent.** The first block returns 201, a repeat returns 200, and both carry the same `{data: {member_id, blocked_at}}`.
- **There is no unblock or block list in v1,** because the spec lists only `POST /blocks`. Cost if wrong: add `GET /blocks` and `DELETE /blocks/{id}`. Hidden matches reappear on unblock, as the README already says.
- **Duplicate reports:** while the reporter's earlier report on the same member is still open, `POST /reports` returns that report with 200 and creates nothing (no duplicates in the staff queue). Once staff have resolved it, a new report creates a new row (201).
- **Report details:** `details` is optional, up to 1,000 characters, and required when `reason` is `other`.
- **"Report and block":** an optional `block: true` also blocks the member in the same transaction. This is the common "Report and block" option in dating apps. With `block: true`, a repeat report (200) still makes sure the block exists.
- **The response** for `POST /reports` is `{data: {id, member_id, reason, status, created_at, blocked}}`. It never includes staff fields (resolver or resolution note).
- **Rate limit:** a named limiter `reports`, 10 per hour per member, keyed `reports:{user id}`, applied only to `POST /reports`. Blocks use the group's shared limit of 60 a minute. The number lives in a new `config/safety.php` as `reports_per_hour`, next to `report_details_max_length` 1000.
- **Locking:** both writes run in `DB::transaction(fn, 3)`, which retries on deadlock. Inside it, lock both member rows in ascending id order first, exactly as `User::swipeOn` does (`static::whereKey([$a, $b])->orderBy('id')->lockForUpdate()->get()`). That way the lock order matches swipes, and blocks and reports serialise per pair.
- **Both endpoints are open to any active member,** onboarded or not, because safety comes first. They use no `EnsureMemberIsOnboarded`.

## Global Constraints

- **No new Composer or npm dependencies.** No new folders under `app/`. The one new config file is `config/safety.php`.
- **Routes:**
  - New routes go in the existing authenticated group in `routes/api.php`.
  - `Route::post('blocks', BlockController::class)->name('blocks.store')`.
  - `Route::post('reports', ReportController::class)->middleware('throttle:reports')->name('reports.store')`.
  - Both are invokable controllers in `app/Http/Controllers/Api/V1/`.
  - Form requests live in `app/Http/Requests/Api/V1/` with no `authorize()`, and carry member-friendly `messages()`, as `UpdatePreferencesRequest` does.
- **Validation:** `member_id` is `required`, `integer`, `exists:users,id` and `not_in:` the requester's id. Error copy is as in Rulings.
- **Values:** enum values go on the wire as backing strings. Timestamps are ISO 8601.
- **Tests:**
  - Create them with `php artisan make:test --phpunit <Name>`, with the `test_` prefix and `RefreshDatabase`.
  - API tests go in `tests/Feature/Api/`, model tests in `tests/Feature/Models/`.
  - Use `$this->tokenFor($member)` with `withToken()`, and call `$this->app['auth']->forgetGuards()` between requests in one test.
  - Use `BlockFactory`, `ReportFactory` (with its `dismissed()` state) and `UserMatchFactory`.
- **Before committing:**
  - Run `vendor/bin/pint --dirty --format agent` before every commit.
  - Commit messages end with:
    ```
    Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
    Claude-Session: https://claude.ai/code/session_01TXFTEWW7G5raNGa3tDhyGb
    ```
- **Branch:** `feature/safety-api`, never `main`.

## Fable review amendments (binding; they override anything above or below)

**B1. Self-check in the model.**
- `User::block(int $memberId)` and `User::report(int $memberId, ...)` take ids, as `swipeOn` does.
- They throw `ValidationException` on `member_id` when `$memberId === $this->id`, with "You can't block yourself." / "You can't report yourself.". `not_in` alone is bypassed by `"+5"`.
- Both invalid-target providers get a `"+<own id>"` case.

**B2. Report status default.** Add `protected $attributes = ['status' => ReportStatus::Open->value]` to `Report`, and add `app/Models/Report.php` to Task 2's files.

**B3. Missing rows under the lock.** `lockPairWith(int $memberId)` throws `ValidationException` on `member_id` with "This member isn't available." when fewer than 2 rows come back.

**B4. Copy for unknown members.** An unknown member is "This member isn't available." (the `exists` message), the same as swipes. That replaces "This member doesn't exist."

**B5. Deck test split.** In `BlockTest`:
- `test_block_removes_each_from_the_others_deck` uses an unswiped pair, asserts each is in the other's deck before the block, then asserts both are absent after it.
- `test_block_hides_match_without_deleting` uses a matched pair, asserts the match is visible first, then hidden for both after the block, with the `matches` and `swipes` rows kept.
- `test_blocked_member_disappears_from_matches_list` asserts B is listed before the block.

**B6. Duplicate reports are de-duplicated per (reporter, reported, reason).**
- While the reporter has an open report on that member with the same reason, the request returns it (200).
- A different reason creates a new report (201), so new information reaches staff.
- Test: `test_different_reason_creates_a_new_report`.

**B7. Throttle (ruling).** 422s and repeats also count toward `reports_per_hour`. This is accepted and documented in the README row.
- The limiter key follows the existing style: `'reports:'.($request->user()?->id ?: $request->ip())`.
- The throttle test sets `config(['safety.reports_per_hour' => 2])` and expects the 3rd request to be 429.

**B8. Onboarded members only (ruling, reverses the last Ruling).** Both routes use `EnsureMemberIsOnboarded` (409 "Finish your profile first."). Nobody can see an unfinished member and they have no matches, so they have nobody to block or report, and this stops throwaway OTP accounts from spamming blocks and reports.
- Test it in each API test file: `test_unfinished_member_gets_409`.
- This replaces `test_unfinished_member_can_block`.

**B9. `blocked` and the block inside a report.**
- `report()` calls `$this->block($memberId)`: a nested transaction, so a deadlock propagates to the outer retry.
- The controller computes `blocked` with `$request->user()->blocksGiven()->where('blocked_id', $id)->exists()` and passes it to the resource with `additional` or a constructor argument.
- Tests: `test_repeat_with_block_flag_still_blocks`, and `test_blocked_is_true_when_already_blocking_without_flag`.

**B10. No Livewire assertion in `ReportsTest`.** Asserting that `Report::open()` contains the report is enough; `ReportResourceTest` covers the panel. `test_response_has_no_staff_fields` becomes an exact-keys assertion on the 200 repeat.

**B11. The commit trailer stays as written,** following this session's attribution instruction.

## Review Focus

1. **Blocking a matched member** hides the match from `GET /matches` and removes each from the other's deck, but deletes nothing. Covered in Task 1.
2. **Reporting a member you can no longer see** (you blocked them, they blocked you, or they are banned) is accepted. Covered in Task 2.
3. **A double tap or repeat** creates no duplicate block or duplicate open report. Covered in Tasks 1 and 2.
4. **Blocking or reporting yourself, or an unknown id,** is a 422 with member-friendly copy. Covered in Tasks 1 and 2.
5. **Report spam:** the 11th report within an hour is a 429, and staff-only fields never appear in the response. Covered in Task 2.

---

### Task 1: Blocks

**Files:**
- Create: `config/safety.php`, `app/Http/Controllers/Api/V1/BlockController.php`, `app/Http/Requests/Api/V1/StoreBlockRequest.php`
- Modify: `app/Models/User.php`, `routes/api.php`
- Test: `tests/Feature/Models/BlockTest.php`, `tests/Feature/Api/BlocksTest.php`

**Interfaces:**
- Produces:
  - `config/safety.php` with `reports_per_hour` 10 and `report_details_max_length` 1000. Task 2 uses both.
  - `User::block(User $member): Block`. It is idempotent: it returns the existing block, or the new one with `wasRecentlyCreated`. It runs in `DB::transaction(fn, 3)`, locks both member rows in id order first, then calls `$this->blocksGiven()->firstOrCreate(['blocked_id' => $member->id])`. Task 2 calls it.
  - `User::lockPairWith(int $memberId): Collection<int, User>`, which locks this member's row and the other's in id order and returns them. It must be called inside a transaction. Refactor `User::swipeOn` to use it, with no behaviour change. Task 2 uses it too.
  - `BlockController` returns 201 or 200 with `{data: {member_id, blocked_at}}`.

- [ ] **Step 1: Write the failing tests**
  - `BlockTest` (model):
    - `test_block_is_idempotent`: two calls give one row; the first is `wasRecentlyCreated`, the second is not.
    - `test_block_hides_match_and_deck_both_ways_without_deleting`:
      - A and B match and pass each other's deck filters. Use helpers like those in `tests/Feature/Models/SwipeTest.php`.
      - After `A->block(B)`: `UserMatch::visibleTo(A)` and `UserMatch::visibleTo(B)` are both empty; B is not in `User::inDeckOf(A)` and A is not in `User::inDeckOf(B)`.
      - The `matches` and `swipes` rows still exist.
  - `BlocksTest` (API):
    - `test_requires_token`: 401.
    - `test_blocks_member_returns_201_then_200`: check the shape, `member_id` and an ISO `blocked_at`.
    - `test_unfinished_member_can_block`: 201.
    - `test_can_block_banned_or_already_blocking_member`: blocking a banned member gives 201; blocking a member who already blocked you gives 201, so both directions exist.
    - `test_rejects_invalid_targets`: a data provider:
      - yourself → `member_id` with "You can't block yourself.";
      - 999999 → "This member doesn't exist.";
      - `'abc'` → `member_id`;
      - missing → `member_id`.
    - `test_blocked_member_disappears_from_matches_list`: A and B are matched. A blocks B through the API. A's `GET /matches` no longer lists B.

- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement the config, `lockPairWith` (and refactor `swipeOn` to use it), `block`, the request, the controller and the route.
- [ ] **Step 4:** Run the new tests, `SwipeTest` and the full suite. Expect PASS.
- [ ] **Step 5:** Run pint, then commit `feat: block members`.

### Task 2: Reports

**Files:**
- Create: `app/Http/Controllers/Api/V1/ReportController.php`, `app/Http/Requests/Api/V1/StoreReportRequest.php`, `app/Http/Resources/MemberReportResource.php`
- Modify: `app/Models/User.php`, `app/Providers/AppServiceProvider.php`, `routes/api.php`, `README.md`, `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md` (mark roadmap step 7 done)
- Test: `tests/Feature/Models/ReportFilingTest.php`, `tests/Feature/Api/ReportsTest.php`

**Interfaces:**
- Consumes: `User::lockPairWith`, `User::block` and `config('safety.*')` (Task 1).
- Produces:
  - `User::report(User $member, ReportReason $reason, ?string $details, bool $alsoBlock = false): Report`.
    - It runs in `DB::transaction(fn, 3)`. Inside, in order:
      1. lock the pair;
      2. if this member has an open report on `$member`, use it (not recently created);
      3. otherwise create one through `$this->reportsFiled()->create([...])`, with status `open`;
      4. if `$alsoBlock`, call the block (`firstOrCreate`) inside the same transaction.
    - It returns the report.
  - `MemberReportResource`: `id`, `member_id` (`reported_id`), `reason`, `status`, `created_at` (ISO 8601), and `blocked` (bool: whether a block from the reporter on that member now exists). It has no staff fields.
  - `StoreReportRequest` rules:
    - `member_id`: as in Global Constraints;
    - `reason`: `required`, `Rule::enum(ReportReason::class)`;
    - `details`: `nullable`, `string`, `max:` `report_details_max_length`, `required_if:reason,other`;
    - `block`: `sometimes`, `boolean`.
    - Message for `details.required_if`: "Tell us what happened."
  - A named rate limiter `reports` in `AppServiceProvider`: `Limit::perHour(config('safety.reports_per_hour'))->by('reports:'.$request->user()->id)`.
  - `ReportController` returns 201 or 200 with `MemberReportResource`.

- [ ] **Step 1: Write the failing tests**
  - `ReportFilingTest` (model):
    - `test_repeat_while_open_returns_the_same_report`: one row.
    - `test_new_report_after_resolution`: the first report is dismissed, so a second call creates a second row.
    - `test_also_block_blocks_in_the_same_call`.
  - `ReportsTest` (API):
    - `test_requires_token`.
    - `test_files_report_visible_to_staff`:
      - The response is 201 with exactly the keys `id`, `member_id`, `reason`, `status`, `created_at` and `blocked`, with `status` `open` and `blocked` false.
      - The report appears in `Report::open()`.
      - It shows on the Filament `ListReports` page: use `Livewire::test` with `actingAs($admin, 'admin')`, as in `tests/Feature/Filament/Resources/ReportResourceTest.php`.
    - `test_report_and_block`: with `block: true`, `blocked` is true and a `blocks` row exists.
    - `test_repeat_returns_200_and_no_duplicate`.
    - `test_can_report_member_you_cannot_see`: a data provider of cases where the viewer blocked the target, the target blocked the viewer, and the target is banned. Each gives 201.
    - `test_validates_input`: a data provider:
      - `reason: 'rude'` → `reason`;
      - `reason: 'other'` with no details → `details` with "Tell us what happened.";
      - 1,001-character details → `details`;
      - yourself → `member_id` with "You can't report yourself.";
      - an unknown member → `member_id`.
    - `test_eleventh_report_in_an_hour_is_throttled`: 10 reports on 10 different members are 201, and the 11th is 429.
    - `test_response_has_no_staff_fields`: the 201 response, and the 200 repeat response, contain neither `resolution_note`, `resolved_by` nor `resolved_at`.

- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement the limiter, `report`, the request, the resource, the controller and the route.
- [ ] **Step 4: Update the docs.**
  - README "API (v1)" rows:
    - `POST /blocks`: `{member_id}`; 201, then 200; hides the member both ways and hides any match; no unblock in v1.
    - `POST /reports`: `{member_id, reason, details?, block?}`; 201, or 200 while your earlier report is open; 10 per hour; reasons are `fake_profile`, `inappropriate_photos`, `harassment`, `scam`, `underage`, `other`; `details` is required for `other`.
  - Mark roadmap step 7 done.
- [ ] **Step 5:** Run `php artisan test --compact`. Expect PASS for the full suite.
- [ ] **Step 6:** Run pint, then commit `feat: report members`.
