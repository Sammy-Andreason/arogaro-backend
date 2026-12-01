# AroGaro MVP Step 6: Swipes and Matches Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:**
- `POST /api/v1/swipes` records a like or pass on a member from the viewer's deck. When two members like each other it creates a match, and the response says `matched: true`.
- `GET /api/v1/matches` lists the viewer's matches, newest first, paginated.

**Architecture:**
- **`User::swipeOn()` holds the swipe logic,** following the "logic on models" rule of earlier steps:
  - a repeat swipe on the same member is idempotent;
  - the target must currently be in the viewer's deck (`inDeckOf`);
  - both members' rows are locked in id order, so two simultaneous likes from each side still produce the match;
  - the match is created through a race-safe `UserMatch::between()`.
- **`UserMatch::visibleTo()`** hides a match whose other member is no longer active, or when either member has blocked the other. Step 7's blocks then hide matches with no extra work.
- **Both endpoints show the other member with step 5's public `MemberCardResource`,** without a score.

**Tech Stack:** PHP 8.5, Laravel 13.44, Sanctum 4, PHPUnit 12, SQLite locally; production MySQL or Postgres.

**Spec:** `../docs/mvp-matchmaking.md` (from `backend/`):
- In scope 5: "Like / pass: when two people like each other, it's a match and the match screen shows".
- In scope 6: "Matches list".
- API rows: `POST /swipes` with `{target_id, action: like|pass}` ("the response says if it's a match"), and `GET /matches`.

Roadmap step 6 in `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md`: idempotent per pair; a mutual like creates `UserMatch::between` inside a transaction; the response says `matched: true`.

## Rulings taken in this plan

- **The first swipe on a pair is final.** There is no undo or change in the MVP.
  - A repeat `POST /swipes` for the same target returns 200 with the stored action and the current match state, whatever action the repeat sends.
  - A first swipe returns 201.
- **Eligibility:** a first swipe is accepted only if the target is in the viewer's deck right now, meaning `User::inDeckOf($viewer)->whereKey($targetId)->exists()`. That reuses every Stage 1 rule: active, onboarded, approved photo, preferences both ways, and no block either way.
  - Anything else is a 422 on `target_id`: "This member isn't available."
  - That includes yourself, and a target id that doesn't exist.
- **Only onboarded members can swipe.** The route uses `EnsureMemberIsOnboarded` (409). `GET /matches` does not, because an unfinished member simply has none.
- **The response shape** for a swipe is `{"data": {"target_id", "action", "matched", "match": null | {"id", "matched_at", "member": card}}}`.
  - `match` is present whenever the pair is matched, including on an idempotent repeat.
  - The card has no `match` score key; `MemberCardResource` omits it when `match_score` is not set.
- **Matches list:**
  - Each item is `{"id", "matched_at", "member": card}`.
  - The list is ordered by `created_at` descending, then id descending.
  - Paging uses Laravel's `paginate()` with `per_page` (default 20, max 50, reusing `matching.per_page` and `matching.max_per_page`).
- **Hidden matches:** a match is hidden, not deleted, when the other member is no longer active (banned or suspended) or when a block exists either way. It reappears if they are reactivated or the block is removed. The panel's match counts stay raw counts.
- **Race safety:**
  - A unique-constraint violation on `swipes(swiper_id, target_id)` from a double tap is treated as the idempotent repeat.
  - `UserMatch::between` uses `createOrFirst`, so concurrent creators of the same pair get the same row.

## Global Constraints

- **No new Composer or npm dependencies.** No new folders under `app/`.
- **Routes:**
  - New routes go in the existing authenticated group in `routes/api.php`, under the `api/v1` prefix.
  - `Route::post('swipes', SwipeController::class)->middleware(EnsureMemberIsOnboarded::class)->name('swipes.store')`.
  - `Route::get('matches', MatchController::class)->name('matches.index')`.
  - Both are invokable controllers in `app/Http/Controllers/Api/V1/`.
  - Form requests live in `app/Http/Requests/Api/V1/` with no `authorize()`, as their siblings do.
- **Locking:** both members' rows are locked in ascending id order, inside the same `DB::transaction` that writes the swipe and the match, with `User::whereKey([$a, $b])->orderBy('id')->lockForUpdate()->get()`. SQLite ignores the lock, so the race itself is untested; the ordering prevents deadlocks on MySQL and Postgres.
- **Values:** enum values go on the wire as backing strings. Timestamps are ISO 8601 (`toIso8601String()`).
- **Tests:**
  - Create them with `php artisan make:test --phpunit <Name>`, with the `test_` prefix and `RefreshDatabase`.
  - API tests go in `tests/Feature/Api/`, model tests in `tests/Feature/Models/`.
  - Use `$this->tokenFor($member)` with `withToken()`, and call `$this->app['auth']->forgetGuards()` between requests in one test.
  - Build members who pass each other's deck filters by pinning gender, `interestedIn`, an exact birthday, preferences, home dzongkhag and one approved photo. See the helpers in `tests/Feature/Models/DeckFilterTest.php`.
  - Use `SwipeFactory` `like()`/`pass()`, `UserMatchFactory` and `BlockFactory`.
- **Before committing:**
  - Run `vendor/bin/pint --dirty --format agent` before every commit.
  - Commit messages end with:
    ```
    Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
    Claude-Session: https://claude.ai/code/session_01TXFTEWW7G5raNGa3tDhyGb
    ```
- **Branch:** `feature/swipes-matches`, never `main`.

## Fable review amendments (binding; they override anything above or below)

**A1. `UserMatch::visibleTo` moves to Task 1,** and its form is fixed:
- `#[Scope] visibleTo(Builder $query, User $viewer)` = `involving($viewer)`, plus the `userOne` member active, plus the `userTwo` member active, plus no `blocks` row between `user_one_id` and `user_two_id` in either direction.
- Use `whereHas` on both user relations with `status = active`, and a `whereNotExists` on `blocks` that matches the pair both ways.
- The viewer is always active, because `EnsureMemberIsActive` runs first.
- Task 3 consumes this scope and no longer creates it.

**A2. `UserMatch::between` and its test are dropped.**
- `firstOrCreate` already falls through to `createOrFirst` with a savepoint, so it is race-safe as it stands. `UserMatchTest` already covers the canonical order.
- Remove `test_between_returns_the_same_row_in_either_order` from Task 1.

**A3. `User::swipeOn` gets a new algorithm.** It replaces Task 1's steps 1–4.
1. **Fast path, read-only:**
   - If this member already swiped `$targetId`, return that swipe and `created: false`.
   - Return `match` = `UserMatch::visibleTo($this)` restricted to the pair (canonical ids) `->first()`, or null.
   - Never call `between()` here.
2. If `! static::query()->inDeckOf($this)->whereKey($targetId)->exists()`, throw the 422 on `target_id`: "This member isn't available."
3. Wrap the rest in `DB::transaction(fn, 3)`, which retries on deadlock. In this exact order:
   1. **Lock first:**
      - `User::whereKey([$this->id, $targetId])->orderBy('id')->lockForUpdate()->get()`.
      - Run no plain SELECT in the transaction before this lock: on MySQL REPEATABLE READ the snapshot starts at the first non-locking read.
      - If fewer than 2 rows come back, throw the same 422.
   2. **Re-check under the lock:**
      - the existing swipe (if one is found, behave like the fast path);
      - `inDeckOf` (if it fails, throw the 422).
   3. **Insert:** `$this->swipesGiven()->createOrFirst(['target_id' => $targetId], ['action' => $action])`, with `created` taken from `$swipe->wasRecentlyCreated`.
   4. **Match:** only when the action is `like` and `created` is true, read the reciprocal like with `->lockForUpdate()`, and if it exists `$match = UserMatch::between(...)`. Otherwise `$match` is the visible match for the pair, or null.
4. There is no outer catch of `UniqueConstraintViolationException`: `createOrFirst` handles the double tap.

`swipeOn` returns `array{swipe: Swipe, match: ?UserMatch, created: bool, target: User}`, where `target` is the locked target row (or the found one on the fast path), so the controller never lazy-loads it.

**A4. A repeat swipe on a pair whose match is now hidden** (the other member was banned or suspended, or a block exists) returns 200 with the stored action and `matched: false`, `match: null`.
- Test it in Task 1: `test_repeat_on_hidden_match_reports_not_matched`.
- Test it in Task 2: `test_repeat_after_block_hides_the_match`.

**A5. Member for `MatchResource`:**
- `MatchResource` computes `member` itself: `MemberCardResource::make($this->otherUser($request->user()))`.
- Drop every `setRelation('member')`.
- `SwipeController` sets the locked target on the match before returning it, with `$match->setRelation($match->user_one_id === $target->id ? 'userOne' : 'userTwo', $target)`, and loads `approvedPhotos` and `interests` on the target first.

**A6. Paging:** `GET /matches` calls `paginate($perPage)->withQueryString()`.

**A7. Throttle (ruling):** swipes share the group's `throttle:60,1`, meaning one swipe a second sustained, which is plenty for the MVP. No dedicated limiter. Cost if wrong: add a named `swipes` limiter and move the route out of the shared throttle.

**A8. 409 copy:**
- `EnsureMemberIsOnboarded` now says "Finish your profile first.", because it guards swipes too.
- Update `DiscoverTest`, `DeckFilterTest` if it asserts the text, and the README.
- Do this in Task 2.

**A9. Step 7 note** (README "Notes for later steps" bullet in Task 3): block and report writes must run in `DB::transaction(fn, 3)` too. They take foreign-key share locks that can deadlock against the swipe locks.

**A10. Test fixes:**
- `test_target_must_be_in_the_deck` uses the string-case provider pattern from `DeckFilterTest::failingCases`: static names, with the models built in the test body.
- `test_hides_matches_with_inactive_or_blocked_members` also includes a suspended member.
- `test_query_count_is_constant` copies `DiscoverTest`'s warm-up pattern, keeping token creation and the activity update outside the counted window.
- Replace `test_unfinished_member_gets_empty_list` with `test_member_with_only_hidden_matches_gets_empty_list`.

**A11. Empty photos:** a matched member whose approved photos were later removed shows `photos: []`. This is accepted.

**A12. The commit trailer stays as written,** following this session's attribution instruction.

## Review Focus

1. **A double tap, or a repeat with a different action** (pass, then like). The second call returns 200 with the first stored action, creates no second row, and never creates a match by itself. Covered in Tasks 1 and 2.
2. **The second like of a mutual pair** creates exactly one match, whichever member likes last. A like after the other member passed creates none. Covered in Task 1.
3. **Swiping a member who is not in the deck** (yourself, banned, blocked either way, outside preferences, unknown id, no approved photo) is a 422 and writes nothing. Covered in Tasks 1 and 2.
4. **A match whose other member was later banned, or blocked either way,** disappears from `GET /matches` without being deleted. Covered in Task 3.
5. **The matches list never exposes the other member's phone, last name, birthday or non-approved photos,** and paging works. Covered in Task 3.

---

### Task 1: Swipe and match logic on the models

**Files:**
- Modify: `app/Models/User.php`, `app/Models/UserMatch.php`
- Test: `tests/Feature/Models/SwipeTest.php`

**Interfaces:**
- Produces:
  - `UserMatch::between(User $a, User $b): self`, now with `createOrFirst` on the canonical pair (lower id first). The signature is unchanged.
  - `User::swipeOn(int $targetId, SwipeAction $action): array{swipe: Swipe, match: ?UserMatch, created: bool}`. `$this` is the swiper. It works like this:
    1. If this member already swiped `$targetId`, return that swipe, the existing `UserMatch` for the pair (or null) and `created: false`. Nothing is written.
    2. Otherwise, if `! static::query()->inDeckOf($this)->whereKey($targetId)->exists()`, throw `ValidationException::withMessages(['target_id' => "This member isn't available."])`.
    3. Otherwise, in one `DB::transaction`:
       1. lock both rows in id order (see Global Constraints);
       2. create the swipe through `$this->swipesGiven()->create([...])`;
       3. if the action is `like` and the target has a `like` swipe on this member, call `UserMatch::between($this, $target)`;
       4. return the swipe, the match or null, and `created: true`.
    4. If the insert throws `UniqueConstraintViolationException` (a double tap that slipped past step 1), re-read the stored swipe and the match outside the failed transaction, and return them with `created: false`.

- [ ] **Step 1: Write the failing tests** (`SwipeTest`)
  - Use private helpers `viewer()` and `candidate()`, as in `DeckFilterTest`, that build two members who pass each other's filters.
  - `test_like_without_reciprocal_creates_no_match`: one `swipes` row with `action` like; `match` is null and `created` is true.
  - `test_mutual_like_creates_one_match`:
    - A likes B, then B likes A.
    - The second call returns a match, there is one `matches` row with the lower id first, and both calls' swipes exist.
  - `test_like_after_pass_creates_no_match`: B passed A, then A likes B. No match.
  - `test_repeat_swipe_is_idempotent_and_keeps_first_action`:
    - A passes B, then `swipeOn(B, like)`.
    - It returns the pass with `created: false`, there is still one row, and no match.
  - `test_repeat_on_matched_pair_returns_the_match`: after a mutual like, repeating A's like returns the same match id with `created: false`.
  - `test_target_must_be_in_the_deck`: a data provider of named cases. Each throws `ValidationException` with a `target_id` error, and no `swipes` row is written. The cases:
    - **yourself**;
    - **unknown id** (999999);
    - **banned target**;
    - **target blocked the viewer**;
    - **viewer blocked the target**;
    - **target outside the viewer's age range**;
    - **target with only a pending photo**.
  - `test_between_returns_the_same_row_in_either_order`: `between($a, $b)` and `between($b, $a)` return the same id, with one row.

- [ ] **Step 2:** Run the test file. Expect FAIL: `swipeOn` does not exist.
- [ ] **Step 3:** Implement `UserMatch::between` with `createOrFirst`, and `User::swipeOn`.
- [ ] **Step 4:** Run the test file, then the full suite. Expect PASS.
- [ ] **Step 5:** Run pint, then commit `feat: swipe and match logic`.

### Task 2: `POST /swipes`

**Files:**
- Create: `app/Http/Controllers/Api/V1/SwipeController.php`, `app/Http/Requests/Api/V1/StoreSwipeRequest.php`, `app/Http/Resources/MatchResource.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/Api/SwipesTest.php`

**Interfaces:**
- Consumes: `User::swipeOn()` and `UserMatch` (Task 1), `MemberCardResource` (step 5), and the `EnsureMemberIsOnboarded` middleware.
- Produces:
  - `StoreSwipeRequest` rules: `target_id`: `required`, `integer`; `action`: `required`, `Rule::enum(SwipeAction::class)`.
  - `MatchResource` wraps a `UserMatch` for a given viewer: `id`, `matched_at` (the match's `created_at` as ISO 8601), and `member` (a `MemberCardResource` of the other member).
    - The controller decides who the other member is with `$match->otherUser($viewer)`.
    - Set `$match->setRelation('member', $other)` so the resource reads `$this->member`.
    - Load `approvedPhotos` and `interests` on the other member before building the card.
  - `SwipeController::__invoke(StoreSwipeRequest $request): JsonResponse` returns:
    ```json
    {"data": {"target_id": 5, "action": "like", "matched": true, "match": {...} | null}}
    ```
    The status is 201 when `created` is true and 200 otherwise.

- [ ] **Step 1: Write the failing tests** (`SwipesTest`)
  - `test_requires_token`: 401.
  - `test_unfinished_member_gets_409`.
  - `test_validates_input`: a data provider:
    - missing `target_id` → `target_id`;
    - `target_id: 'abc'` → `target_id`;
    - `action: 'superlike'` → `action`;
    - missing `action` → `action`.
  - `test_like_returns_201_not_matched`: `data.matched` is false and `data.match` is null.
  - `test_second_like_returns_the_match_card`:
    - B likes A through the API. Then A likes B (forget guards between requests).
    - The response is 201, `data.matched` is true, and `data.match.member.id` is B.
    - `data.match.member` has `photos`, has no `match` key and no `phone`.
    - `data.match.matched_at` is an ISO 8601 string.
  - `test_repeat_swipe_returns_200_with_stored_action`: pass, then like the same target. The response is 200 with `data.action` `pass`.
  - `test_unavailable_target_is_422`: a banned target gives 422 on `target_id` with "This member isn't available."

- [ ] **Step 2:** Run it. Expect FAIL: route `swipes.store` not defined.
- [ ] **Step 3:** Implement the request, resource, controller and route.
- [ ] **Step 4:** Run the test file, then the full suite. Expect PASS.
- [ ] **Step 5:** Run pint, then commit `feat: swipe endpoint`.

### Task 3: `GET /matches`

**Files:**
- Create: `app/Http/Controllers/Api/V1/MatchController.php`, `app/Http/Requests/Api/V1/ListMatchesRequest.php`
- Modify: `app/Models/UserMatch.php`, `routes/api.php`, `README.md`, `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md` (mark roadmap step 6 done)
- Test: `tests/Feature/Api/MatchesTest.php`

**Interfaces:**
- Consumes: `MatchResource` (Task 2) and `UserMatch::involving()`.
- Produces:
  - `#[Scope] UserMatch::visibleTo(Builder $query, User $viewer): void`. It applies `involving($viewer)`, then requires that the other member is active and that no block exists either way between the viewer and the other member. Use `whereExists` / `whereNotExists` subqueries on `users` and `blocks`. The other member's id is the `CASE` expression `case when user_one_id = ? then user_two_id else user_one_id end`, or two `orWhere` branches. Keep it portable SQL.
  - `ListMatchesRequest`: `per_page`: `sometimes`, `integer`, `min:1`, `max:` `matching.max_per_page`; `page`: `sometimes`, `integer`, `min:1`.
  - `MatchController::__invoke(ListMatchesRequest $request): AnonymousResourceCollection`:
    - It runs `UserMatch::visibleTo($viewer)->latest()->orderByDesc('id')->with(['userOne.approvedPhotos', 'userOne.interests', 'userTwo.approvedPhotos', 'userTwo.interests'])->paginate($perPage)`.
    - It sets the `member` relation on each item to `otherUser($viewer)`.
    - It returns `MatchResource::collection(...)`.
    - The query count must be constant in the number of matches.

- [ ] **Step 1: Write the failing tests** (`MatchesTest`)
  - `test_requires_token`: 401.
  - `test_lists_matches_newest_first_with_public_cards`:
    - Three matches with distinct `created_at` (use `travel`).
    - `data.*.id` is in newest-first order, and each `data.*.member.id` is the other member, never the viewer.
    - The cards have no `phone`, `last_name` or `birthday`, and show only approved photos.
  - `test_hides_matches_with_inactive_or_blocked_members`:
    - Four matches: one normal; one whose other member is banned; one where the viewer blocked the other; one where the other blocked the viewer.
    - Only the normal one is listed. The `matches` table still has 4 rows.
  - `test_reactivated_member_reappears`: ban, then reactivate through `changeStatus`, and the match is listed again.
  - `test_paginates`: five matches, `per_page=2`. `meta.total` is 5, `meta.last_page` is 3, and the pages hold disjoint ids.
  - `test_unfinished_member_gets_empty_list`: 200 with `data` `[]`.
  - `test_query_count_is_constant`: make a warm-up request, then compare query counts with 2 matches and with 6.

- [ ] **Step 2:** Run it. Expect FAIL: route `matches.index` not defined.
- [ ] **Step 3:** Implement the scope, request, controller and route.
- [ ] **Step 4: Update the docs.**
  - README "API (v1)" rows:
    - `POST /swipes`: `{target_id, action}`; 201 the first time, 200 on a repeat (the first action stands); `matched` and the `match` card; 422 when the member isn't in your deck; 409 until the profile is complete.
    - `GET /matches`: newest first, paginated, public cards.
  - README bullets:
    - Swipes can't be undone in the MVP.
    - Matches with banned or suspended members, or across a block, are hidden, not deleted.
  - Mark roadmap step 6 done.
- [ ] **Step 5:** Run `php artisan test --compact`. Expect PASS for the full suite.
- [ ] **Step 6:** Run pint, then commit `feat: matches list`.
