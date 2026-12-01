# AroGaro MVP Step 5: Discover Deck Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `GET /api/v1/discover` returns a signed-in member's deck: the candidates who pass the spec's Stage 1 hard filters, ranked by the Stage 2 match score (0–100), and paginated.

**Architecture:**
- **Stage 1** is an Eloquent scope, `User::inDeckOf(User $viewer)`. Every filter runs in portable SQL.
- **Stage 2** is `User::matchScoreFor(User $candidate, array $weights): int`, computed in PHP.
- **The controller:**
  - loads the match weights once per request with `Setting::matchWeights()`;
  - fetches a capped candidate pool with only the columns and interests that scoring needs;
  - scores and sorts the pool in PHP;
  - slices out the requested page;
  - eager-loads approved photos for that page only;
  - returns each candidate through a new public `MemberCardResource`, with its `match` score.
- **No new folders:** domain logic stays on the model, as in earlier steps.

**Tech Stack:** PHP 8.5, Laravel 13.44, Sanctum 4, PHPUnit 12, SQLite locally; production MySQL or Postgres.

**Spec:** `../docs/mvp-matchmaking.md` (from `backend/`), sections "Matching" (Stage 1, Stage 2) and the API row `GET /discover` ("Ranked deck, paginated"). Roadmap step 5 in `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md`:
- the deck requires an approved photo;
- a separate public profile resource is used.

## Rulings taken in this plan

- **The viewer must be onboarded.** A viewer who isn't gets `409 {"message": "Finish your profile to see matches."}`. A deck is meaningless without their gender, age and preferences.
- **Candidates must have an approved photo** on top of `discoverable()`, which means active and onboarded. The deck shows only approved photos.
- **Ranking is computed in PHP over a capped pool.**
  - The pool is the `matching.candidate_pool` = **500** most recently active candidates who pass Stage 1.
  - It is ordered by `last_active_at` descending, then id, with never-active members last.
  - The cap bounds the work per request. At Bhutan's scale, the pool is usually the whole filtered set.
- **Pagination:**
  - `page` and `per_page` are `LengthAwarePaginator` over the ranked pool. `per_page` defaults to 20 and is capped at 50.
  - The ranking is recomputed on every request, so the deck shifts as members swipe or become active.
  - The app should treat it as "the next best cards" and re-request page 1 after swiping through a page.
- **Age fit** ("full points near the middle of A's range, tapering to the edges"):
  - Let `mid = (min + max) / 2` and `half = (max − min) / 2`.
  - The fit is `1 − 0.5 × |age − mid| / half`: full points at the middle, half points at either edge.
  - When `min == max` the fit is 1.
  - Edges keep half points because the candidate is still inside the range the viewer asked for.
- **Purpose "half if one is Open to chat"** applies only when the purposes differ and one of them is `open_to_chat`.
- **Missing data:**
  - No shared interests, or none at all, scores 0 for interests (no division by zero).
  - Empty or missing languages score 0 for language.
  - A missing qualification on either side scores 0 for qualification.
- **Rounding and boosts:**
  - The score is the weighted sum plus boosts, rounded half-up to an integer and capped at 100.
  - "Recently active" means `last_active_at` within `matching.boosts.recently_active_days` (3) days of now.
- **The public card shows:**
  - first name only (no last or middle name, no phone);
  - age (no birthday) and zodiac;
  - gender, home dzongkhag, purpose, qualification and languages;
  - interest names, bio, the verified flag;
  - approved photos (`id`, `url`, `position`);
  - `match`.
  - It shows neither the candidate's preferences nor their account status.

## Global Constraints

- **No new Composer or npm dependencies.** No new folders under `app/`.
- **Routes:**
  - The route is `Route::get('discover', DiscoverController::class)->name('discover')`, an invokable controller in `app/Http/Controllers/Api/V1/`.
  - It goes inside the existing `auth:sanctum` + `EnsureMemberIsActive` + `throttle:60,1` + `RecordMemberActivity` group in `routes/api.php`, under the `api/v1` prefix.
- **New config, `config/matching.php`:**
  - `candidate_pool` 500;
  - `per_page` 20;
  - `max_per_page` 50.
  - Weights come only from `Setting::matchWeights()`, called once per request. Boosts come only from `config('matching.boosts')`: `recently_active` 3, `recently_active_days` 3, `verified` 2.
- **Portable SQL:**
  - No database-specific functions.
  - Never-active-last ordering uses `orderByRaw('case when last_active_at is null then 1 else 0 end')`, then `orderByDesc('last_active_at')`, then `orderBy('id')`.
  - Age bounds are date comparisons on `birthday`, using dates computed in PHP in the app timezone (Asia/Thimphu).
- **Age bounds:**
  - Candidate age ≥ min ⇔ `birthday <= today − min years`.
  - Candidate age ≤ max ⇔ `birthday > today − (max + 1) years`.
  - Both bounds are inclusive in years, so a member whose birthday is today, turning exactly `min`, is in range.
- **Enum values on the wire** are their backing strings.
- **Tests:**
  - Create them with `php artisan make:test --phpunit <Name>`, with the `test_` prefix and `RefreshDatabase`.
  - API tests go in `tests/Feature/Api/`, model tests in `tests/Feature/Models/`.
  - Use `$this->tokenFor($member)` (in `Tests\TestCase`) with `withToken()`.
  - Use `UserFactory` states: `gender()`, `interestedIn()`, `livesIn()`, `aged()`, `verified()`, `banned()`, `suspended()`, `unfinished()`.
  - Use `PhotoFactory->approved()`, `SwipeFactory` (`like()`, `pass()`) and `BlockFactory`.
  - Freeze time (`$this->freezeSecond()`) when a test depends on ages or activity windows.
- **Before committing:**
  - Run `vendor/bin/pint --dirty --format agent` before every commit.
  - Commit messages end with:
    ```
    Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
    Claude-Session: https://claude.ai/code/session_01TXFTEWW7G5raNGa3tDhyGb
    ```
- **Branch:** `feature/discover-api`, never `main`.

## Fable review amendments (binding; they override anything above or below)

- **Birthday bounds:**
  - Bind Carbon instances at midnight: `today()->subYearsNoOverflow($n)`.
  - Never use `toDateString()` or `whereDate`. SQLite stores the `date` cast as `Y-m-d 00:00:00`, so a string bound misses the boundary day.
  - `NoOverflow` keeps 29 February consistent with the `age` accessor.
  - The rules are: age ≥ min ⇔ `birthday <= today()->subYearsNoOverflow(min)`, and age ≤ max ⇔ `birthday > today()->subYearsNoOverflow(max + 1)`.
- **The pool selects full user rows** (500 is fine). The card needs every profile column, so there is no slim column list.
- **Sorting:** the pool already arrives ordered by never-active-last, `last_active_at` descending, then id, and PHP sorts are stable. A single `sortByDesc('match')->values()` is the whole sort.
- **The paginator** is `new LengthAwarePaginator($sorted->forPage($page, $perPage)->values(), $sorted->count(), $perPage, $page, ['path' => $request->url(), 'query' => $request->query()])`.
- **Null preferences:** use `$viewer->preferred_dzongkhags ?? []` (the column is nullable). Language overlap compares backing `->value` strings or uses strict `in_array`. `Collection::intersect` on enums throws.
- **No caching in v1.** Every request re-fetches and re-scores the pool.
- **Viewers without an approved photo** can browse the deck but don't appear in anyone's.
- **Card photos are re-indexed** 1..n by order (`position` is the index among approved photos, not the stored position), so the card doesn't reveal that a hidden photo exists.
- **"Recently active"** means `last_active_at >= now()->subDays(recently_active_days)`, so exactly 3 days counts.
- **`DiscoverRequest`** has no `authorize()` method, like its sibling requests.
- **Deterministic test data:** any test asserting scores or order pins every scoring input on the viewer and every candidate: purpose, qualification, languages, interests, age, home dzongkhag, `verified_at` and `last_active_at`. `UserFactory` randomises them.
- **The commit trailer stays as written,** following this session's attribution instruction.

## Review Focus

1. **Every one-way mismatch must exclude the candidate:**
   - the viewer would see them, but they aren't interested in the viewer's gender;
   - the viewer is outside the candidate's age range;
   - the candidate blocked the viewer.

   Each is a separate case in Task 1's `test_excludes_candidate_failing_one_filter`.
2. **Age boundaries:**
   - A candidate who turns exactly `age_min` today, or is exactly `age_max` the day before their next birthday, is included.
   - One day younger or older is excluded.

   Covered by Task 1's `test_age_range_is_inclusive_in_whole_years`.
3. **Sparse profiles:**
   - Candidates with no interests, no languages or no qualification score without errors or division by zero.
   - A viewer whose weights were edited (for example purpose 0) gets the new ranking.

   Covered in Task 2.
4. **Photos:**
   - A candidate with only pending or rejected photos never appears.
   - The card never shows a pending or rejected photo.

   Covered in Tasks 1 and 3.
5. **The viewer never sees:**
   - themselves;
   - anyone they already liked or passed;
   - a banned, suspended or unfinished member.

   Covered in Task 1.

---

### Task 1: Stage 1 hard filters

**Files:**
- Modify: `app/Models/User.php`, `config/matching.php`
- Test: `tests/Feature/Models/DeckFilterTest.php`

**Interfaces:**
- Produces:
  - `User::approvedPhotos(): HasMany<Photo>`: photos with status `approved`, ordered by position.
  - `#[Scope] protected function inDeckOf(Builder $query, User $viewer): void`. It applies, in this order:
    1. `discoverable()` and `whereKeyNot($viewer->id)`;
    2. `whereHas('photos', approved)`;
    3. gender both ways;
    4. age both ways;
    5. `home_dzongkhag IN` the viewer's `preferred_dzongkhags` values;
    6. no swipe by the viewer on the candidate (`whereDoesntHave('swipesReceived', swiper_id = viewer)`);
    7. no block either way (`whereDoesntHave('blocksReceived', blocker_id = viewer)` and `whereDoesntHave('blocksGiven', blocked_id = viewer)`).
  - Call it as `User::inDeckOf($viewer)`. It assumes an onboarded viewer.
  - Gender, both ways:
    - `whereIn('gender', $viewer->interestedInGenders()` values`)`;
    - `where($viewer->gender->interestColumn(), true)`.
  - Age, both ways:
    - the candidate's `birthday` bounds come from the viewer's preferred range (see Global Constraints);
    - `preferred_age_min <= $viewer->age` and `preferred_age_max >= $viewer->age`.
  - Config: add `candidate_pool`, `per_page` and `max_per_page` to `config/matching.php`, with comments in the file's existing banner style.

- [ ] **Step 1: Write the failing tests** (`DeckFilterTest`)
  - Use a private helper, `viewer()`. It returns an onboarded `Gender::Woman` member, `interestedIn(Gender::Man)`, aged 30, with preferences 25–35 and `[thimphu]`, living in Thimphu.
  - Use a private helper, `candidate(array $state = []): User`. It returns a candidate who passes every filter by default:
    - a man interested in women, aged 30;
    - preferences 25–35, living in Thimphu;
    - one approved photo.
  - `test_includes_candidate_passing_every_filter`.
  - `test_excludes_candidate_failing_one_filter`: a data provider of named cases. Each case builds one otherwise-passing candidate, and the test asserts that candidate is not in `User::inDeckOf($viewer)`. The cases:
    - **wrong gender:** a woman;
    - **not interested in the viewer's gender:** `interestedIn(Gender::Man)`;
    - **candidate too young:** aged 24;
    - **candidate too old:** aged 36;
    - **viewer too old for the candidate:** the candidate's preferences are 18–29;
    - **viewer too young for the candidate:** the candidate's preferences are 31–35;
    - **dzongkhag not selected:** lives in Paro;
    - **liked already:** a `Swipe` from the viewer, `like`;
    - **passed already:** the same with `pass`;
    - **viewer blocked the candidate;**
    - **candidate blocked the viewer;**
    - **banned;**
    - **suspended;**
    - **unfinished;**
    - **only a pending photo;**
    - **only a rejected photo;**
    - **no photo.**

    The provider yields a case name, and the test body builds the case with `candidate`. Providers are static.
  - `test_excludes_the_viewer_themself`: the viewer gets an approved photo and `interestedIn` their own gender as well, so they would pass every other filter. Assert they are absent.
  - `test_candidate_who_swiped_on_viewer_still_appears`: a like and a pass from the candidate to the viewer do not hide the candidate.
  - `test_age_range_is_inclusive_in_whole_years`:
    - With `freezeSecond()`, candidates are born exactly 25 years ago today, and exactly 36 years ago tomorrow (so still 35).
    - Both are included.
    - Candidates born 25 years ago tomorrow (still 24), and exactly 36 years ago today (now 36), are excluded.
  - `test_multiple_dzongkhags_and_genders`: a viewer who prefers Thimphu and Paro and is interested in men and non-binary people sees a non-binary candidate in Paro who is interested in women.

- [ ] **Step 2:** Run `php artisan test --compact tests/Feature/Models/DeckFilterTest.php`. Expect FAIL: the `inDeckOf` scope does not exist.
- [ ] **Step 3:** Implement `approvedPhotos()`, `inDeckOf()` and the config keys.
- [ ] **Step 4:** Run the test file, then the full suite. Expect PASS.
- [ ] **Step 5:** Run pint, then commit `feat: deck hard filters`.

### Task 2: Stage 2 match score

**Files:**
- Modify: `app/Models/User.php`
- Test: `tests/Feature/Models/MatchScoreTest.php`

**Interfaces:**
- Consumes: `Setting::matchWeights()` (array keys `purpose`, `interests`, `language`, `dzongkhag`, `age`, `qualification`) and `config('matching.boosts')`.
- Produces: `User::matchScoreFor(User $candidate, array $weights): int`. `$this` is the viewer.
  - It uses `$this->interests` and `$candidate->interests`. Callers eager-load the ids; it must not issue a query when both relations are loaded.
  - Points:
    - **purpose:** the full weight if identical; half if they differ and either is `open_to_chat`; otherwise 0.
    - **interests:** weight × |shared| ÷ |union| of interest ids, or 0 if the union is empty.
    - **language:** the full weight if at least one `Language` is shared (null or empty means none).
    - **dzongkhag:** the full weight if both have the same `home_dzongkhag`.
    - **age:** weight × the fit defined in Rulings, using the candidate's age and the viewer's preferred range. The fit is clamped to [0, 1].
    - **qualification:** the full weight if the same; half if the levels are one apart (`Qualification::level()`); otherwise 0, including when either is null.
  - Boosts:
    - `boosts.recently_active` when the candidate's `last_active_at` is within `boosts.recently_active_days` days of now;
    - `boosts.verified` when the candidate is verified.
  - The result is `min(100, (int) round($sum))`.

- [ ] **Step 1: Write the failing tests** (`MatchScoreTest`)
  - Each test isolates one signal: it calls `matchScoreFor` with weights that give that signal 100 and every other signal 0, and no boosts. Set `config(['matching.boosts.recently_active' => 0, 'matching.boosts.verified' => 0])`, except in the boost tests.
  - `test_purpose_scores`, a data provider:
    - same purpose → 100;
    - here-to-date vs open-to-chat → 50;
    - open-to-chat vs ready-for-relationship → 50;
    - here-to-date vs ready-for-relationship → 0.
  - `test_interests_score_is_jaccard_overlap`:
    - interests {A, B, C} vs {B, C, D} → 50;
    - identical sets → 100;
    - no interests on either side → 0.
  - `test_language_scores`: one shared language → 100; none shared → 0; a candidate with `languages` null → 0.
  - `test_dzongkhag_scores`: same home → 100; different → 0.
  - `test_age_fit_tapers_from_middle_to_edges`, with a viewer range of 20–40:
    - candidate 30 → 100;
    - 20 → 50;
    - 40 → 50;
    - 25 → 75.
    - A range of 30–30 with candidate 30 → 100.
  - `test_qualification_scores`: same → 100; Degree vs Master → 50; Diploma vs Master → 0; a null qualification on either side → 0.
  - `test_boosts_add_and_score_is_capped`:
    - With the default weights and two pinned identical profiles (every signal full, the candidate mid-range), the base is 100. Adding a verified, recently active candidate still gives 100, because of the cap.
    - With every weight 0 except `age` = 10 and a mid-range candidate, verified and active within 3 days → 10 + 3 + 2 = 15.
    - Active 4 days ago → 12.
    - Active exactly 3 days ago (under `freezeSecond()`) → 15.
  - `test_staff_weights_change_the_score`:
    - Use a pinned pair with the same purpose and no shared interests.
    - Score it with `Setting::matchWeights()` (the defaults).
    - Then `Setting::writeMatchWeights([...defaults, 'purpose' => 0, 'interests' => 55])` (still totals 100), and score again with a fresh `Setting::matchWeights()`.
    - Assert the second score is exactly 30 lower.
  - `test_scoring_runs_no_queries_when_interests_are_loaded`: load interests on both sides, wrap the call in `DB::listen` (or the query log), and assert 0 queries.

- [ ] **Step 2:** Run it. Expect FAIL: the method does not exist.
- [ ] **Step 3:** Implement `matchScoreFor` with small private helpers, one per signal, each returning a 0–1 fraction.
- [ ] **Step 4:** Run the test file, then the full suite. Expect PASS.
- [ ] **Step 5:** Run pint, then commit `feat: match score`.

### Task 3: `GET /discover`

**Files:**
- Create: `app/Http/Controllers/Api/V1/DiscoverController.php`, `app/Http/Requests/Api/V1/DiscoverRequest.php`, `app/Http/Resources/MemberCardResource.php`
- Modify: `routes/api.php`, `README.md`, `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md` (mark roadmap step 5 done)
- Test: `tests/Feature/Api/DiscoverTest.php`

**Interfaces:**
- Consumes: `User::inDeckOf()`, `User::approvedPhotos()` (Task 1) and `User::matchScoreFor()` (Task 2).
- Produces:
  - `DiscoverRequest` rules: `page`: `sometimes`, `integer`, `min:1`; `per_page`: `sometimes`, `integer`, `min:1`, `max:` `matching.max_per_page`.
  - `DiscoverController::__invoke(DiscoverRequest $request): AnonymousResourceCollection|JsonResponse`:
    1. If the viewer is not onboarded, return the 409 from Rulings.
    2. Load `$weights = Setting::matchWeights()` and `$request->user()->load('interests:id')`.
    3. Build the pool: `User::inDeckOf($viewer)`, with the never-active-last ordering from Global Constraints, `limit(candidate_pool)`, and `with('interests:id')`.
    4. Map each candidate to its score and set it as `$candidate->match`. Use an unsaved attribute, or `setAttribute('match', …)`, and keep it out of anything that saves.
    5. Sort by score descending, ties by `last_active_at` descending then id ascending. Use a stable `sortBy` with multiple keys.
    6. Build a `LengthAwarePaginator` over the sorted collection, using `page` and `per_page`, with the request's path and query string.
    7. Eager-load `approvedPhotos` and `interests` (with `name`) on the page's items only, with `Collection::load`.
    8. Return `MemberCardResource::collection($paginator)`.
  - `MemberCardResource` fields:
    - `id`, `first_name`, `age`, `zodiac_sign`, `gender`, `home_dzongkhag`, `purpose`, `qualification`;
    - `languages` (a list, `[]` when null);
    - `bio`, `verified` (bool);
    - `interests`: a list of `InterestResource`;
    - `photos`: a list of `{id, url, position}` from `approvedPhotos`, built inline. Do not reuse `PhotoResource`, which exposes status and rejection reasons;
    - `match` (int).
  - Route: `Route::get('discover', DiscoverController::class)->name('discover')` inside the authenticated group.

- [ ] **Step 1: Write the failing tests** (`DiscoverTest`)
  - Reuse a viewer and candidate setup like Task 1's helpers: copy the two small private helpers, or build with factory states inline.
  - `test_requires_token`: 401.
  - `test_unfinished_viewer_gets_409`: an `unfinished()` viewer gets 409 with the exact message.
  - `test_returns_ranked_cards`:
    - The viewer prefers `[thimphu, paro]` and lives in Thimphu.
    - Three passing candidates, with every scoring input pinned on all four members.
    - Create them worst-first, so the pool's id order is the reverse of the expected ranking:
      1. **Worst:** lives in Paro, different purpose, nothing shared.
      2. **Middle:** lives in Thimphu, same purpose only.
      3. **Best:** lives in Thimphu, same purpose, two shared interests, a shared language.
    - `data.*.id` is best, middle, worst, and `data.0.match` > `data.1.match` > `data.2.match`.
  - `test_staff_weight_change_reorders_the_deck`:
    - Two pinned candidates: A shares purpose only, B shares interests only.
    - With the default weights, A ranks first.
    - After `Setting::writeMatchWeights` with purpose 0 and interests 55, B ranks first.
  - `test_card_is_public_and_shows_only_approved_photos`:
    - A candidate with an approved photo at position 2, a pending one at 1 and a rejected one at 3.
    - The card has exactly the keys listed above (`assertExactJsonStructure` on `data.0`, or compare `array_keys`).
    - `photos` holds only the approved photo.
    - The card contains no `phone`, `last_name`, `birthday`, `status` or `preferred_*`.
    - Assert actual values, not just keys: `first_name`, `age`, `bio`, `languages`, `interests.0.name`, and `photos.0.position` equal to 1 (re-indexed).
  - `test_paginates`:
    - Five candidates, `per_page=2`.
    - Page 1 has 2 items, `meta.total` is 5 and `meta.last_page` is 3.
    - Page 3 has 1 item.
    - The ids across pages are disjoint and together equal all five.
  - `test_per_page_is_validated`: `per_page=51` → 422 on `per_page`; `per_page=0` → 422.
  - `test_swiped_and_blocked_candidates_are_absent`: an end-to-end smoke test of one swipe and one block through the API response. Task 1 covers the full matrix.
  - `test_pool_is_capped_to_most_recently_active`:
    - Set `config(['matching.candidate_pool' => 2])`.
    - Three candidates, active 1, 2 and 10 days ago.
    - `meta.total` is 2, and the 10-day-old candidate is absent.
  - `test_query_count_does_not_grow_with_candidate_count`:
    - Make one warm-up request first, because the Sanctum guard caches the user after the first request.
    - Then count queries with `DB::listen` for a request with 3 candidates, add 7 more, and count again.
    - Both counts are equal.

- [ ] **Step 2:** Run it. Expect FAIL: route `discover` not defined.
- [ ] **Step 3:** Implement the request, resource, controller and route.
- [ ] **Step 4: Update the docs.**
  - README "API (v1)":
    - Add the row `GET /discover`: `page`, `per_page` (default 20, max 50); a ranked public cards with a `match` score; 409 until the profile is complete.
    - Add bullets: the ranking is recomputed per request over the 500 most recently active candidates; the app should re-request page 1 after swiping through a page; cards show only approved photos and the first name.
  - In the roadmap, mark step 5 done, the same way step 4 was marked.
- [ ] **Step 5:** Run `php artisan test --compact`. Expect PASS for the full suite.
- [ ] **Step 6:** Run pint, then commit `feat: discover deck endpoint`.
