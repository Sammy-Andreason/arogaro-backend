# AroGaro MVP Step 4: Profile, Preferences and Photos API Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A signed-in member fills in their profile, preferences and photos from the app, step by step, and becomes "onboarded" (eligible for the deck) once the profile holds everything matching needs.

**Architecture:**
- **Profile:** `PUT /me` takes partial updates, because the app's sign-up is 12 skippable screens that each save their own fields.
- **Preferences:** `PUT /me/preferences` replaces the whole age range and dzongkhag set, because it is one screen.
- **Photos:**
  - `POST /me/photos` re-encodes every upload with GD into a JPEG on the `public` disk. Re-encoding applies the EXIF rotation and then drops all metadata, including GPS location.
  - Uploads start `pending`, and staff review them in the existing photo queue.
  - `DELETE /me/photos/{photo}` removes the photo's row and its file, and keeps positions compact.
- **Onboarding:** after every profile save and every photo upload, `User::completeOnboardingIfReady()` sets `onboarded_at` once the required fields and at least one photo exist. Once set, it is never cleared.
- **Concurrency:** every write locks the member row first, so concurrent writes for the same member can't skip a check.
- **Interest catalogue:** `GET /interests` lists the interests staff manage, so the app can show the tags.

**Tech Stack:** PHP 8.5, Laravel 13.44, Sanctum 4, PHPUnit 12, SQLite, the GD and exif extensions (both installed locally; no Composer change).

**Spec:**
- `../docs/mvp-matchmaking.md` (from `backend/`):
  - **Profile** (in scope 2): gender, who they're interested in, birthday (gives age), home dzongkhag, languages, qualification, purpose, interests, zodiac and photos.
  - **Preferences** (in scope 3): age min and max, and one or more dzongkhags, defaulting to Thimphu.
  - **API rows:** `GET/PUT /me`, `GET/PUT /me/preferences`, `POST /me/photos`.
- The roadmap in `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md`, step 4:
  - age min 18 and min ≤ max;
  - at least one dzongkhag;
  - image validation, the public disk, at most 6 photos;
  - "define the rule that sets `onboarded_at`".
- Design: `../docs/project-overview.md` §4 (sign-up screens 2–11, most with Skip).

## Rulings taken in this plan

- **`home_dzongkhag` is required for onboarding.** The Stage 1 dzongkhag filter needs it. §4 has no screen that collects it, so the app must add one; the README says so.
- **A photo of any status is enough to onboard.** The step 5 deck must additionally require an approved photo. This obligation is recorded in the README and in roadmap step 5.
- **`email` (sign-up screen 12) is not accepted in v1,** because it would need its own verification.
- **Photo URLs are public.** Files live on the `public` disk under unguessable names. Pending and rejected files stay reachable by URL until deleted, and production storage is still open.
- **`UserResource` and `PhotoResource` are for the owner only,** because they expose the phone, status and rejection reasons. Step 5 needs a separate public profile resource.

## Global Constraints

- **No new Composer or npm dependencies.** Images are processed with PHP's GD extension. Do not edit `composer.json`.
- **No new folders under `app/`:** no `Services`, `Support` or `Actions`. Logic lives on models, controllers and form requests.
- **Routes:**
  - All new routes go in `routes/api.php` inside the existing `auth:sanctum` + `EnsureMemberIsActive` + `throttle:60,1` + `RecordMemberActivity` group.
  - URLs are under the `api/v1` prefix.
  - Every route is named: `me.update`, `me.preferences.show`, `me.preferences.update`, `me.photos.store`, `me.photos.destroy`, `interests.index`.
  - Tests call routes with `getJson`/`putJson`/`postJson`/`deleteJson` and `withToken($member->createToken('test')->plainTextToken)`.
  - A test making more than one authenticated request calls `$this->app['auth']->forgetGuards()` between them.
- **Response envelopes:**
  - JSON resources keep Laravel's default `data` wrapper.
  - The verify endpoint keeps returning the member under `user`, through the same `UserResource`.
- **Values on the wire:**
  - Enum values are sent as their backing strings (for example `here_to_date`, `thimphu`, `woman`).
  - Dates use `Y-m-d`.
  - `interested_in` is a list of `Gender` values. It maps onto the three `interested_in_*` booleans through `Gender::interestColumn()`.
- **New `config/profile.php`:**
  - `minimum_age` 18;
  - `maximum_age` 100, the highest age a preference may name and the oldest birthday accepted;
  - `max_photos` 6;
  - `photo_max_kilobytes` 8192;
  - `photo_min_side` 400;
  - `photo_max_side` 4096, the largest accepted upload width or height;
  - `photo_stored_max_side` 1600, the longest side after re-encoding;
  - `photo_jpeg_quality` 85;
  - `max_interests` 10;
  - `bio_max_length` 500.
  - Code reads limits only from here.
- **Protected fields:**
  - `phone`, `phone_verified_at`, `status`, `onboarded_at`, `verified_at` and `last_active_at` stay non-fillable on `User`.
  - `status`, `user_id`, `reviewed_*` and `rejection_reason` stay non-fillable on `Photo`. Write them with `forceFill`.
- **Locking the member:**
  - Lock the member row with `User::whereKey($id)->lockForUpdate()->first()` inside a `DB::transaction`.
  - Run any check that depends on the member's photos or fields against that fresh, locked copy.
  - SQLite ignores the lock, so it is untested; MySQL and Postgres honour it.
- **Generators and tests:**
  - Every Artisan generator runs with `--no-interaction`.
  - Create tests with `php artisan make:test --phpunit <Name>`. They use the `test_` prefix, extend `Tests\TestCase`, use `RefreshDatabase` and live under `tests/Feature/Api/` (model tests under `tests/Feature/Models/`).
  - Use `Storage::fake('public')` in every test that uploads.
  - Data providers are static. Anything that needs the database or `now()` is built in the test body from a value the provider supplies.
  - A validation test asserts the exact error key: item rules report on `field.N`.
- **Before committing:**
  - Run `vendor/bin/pint --dirty --format agent` before every commit.
  - Commit messages end with:
    ```
    Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
    Claude-Session: https://claude.ai/code/session_01TXFTEWW7G5raNGa3tDhyGb
    ```
- **Branch:** work on `feature/profile-api`, never `main`.

## Review Focus

1. **A photo carrying GPS location in its EXIF metadata.** The stored file must carry no EXIF at all, and a sideways phone photo must come out upright, turned the right way. Covered in Task 4 by `test_upload_strips_metadata_and_applies_orientation`.
2. **Half-finished sign-up** (the member skipped screens). `GET /me` and every write must work with null fields. `onboarded_at` stays null until every required field and one photo exist, then sets exactly once. Covered in Task 2 by `test_onboarding_completes_only_when_profile_and_photo_are_present` and in Task 4 by `test_first_photo_can_complete_onboarding`.
3. **A 7th upload, or a corrupt one.**
   - The 7th upload is refused with 422 on `photo`, and no file is left behind.
   - A truncated image is a 422, not a 500.
   - Covered in Task 4.
   - Two uploads racing past the cap are guarded by the row lock, but that is untested.
4. **Touching another member's photo.** Deleting it returns 404 and nothing changes. Covered in Task 4 by `test_cannot_delete_another_members_photo`.
5. **Clearing a required field after onboarding** (for example sending `gender: null`, or `interested_in: []`). It must be refused with 422. Covered in Task 2 by `test_required_fields_cannot_be_cleared`.

---

### Task 1: Member profile read model and interest catalogue

**Files:**
- Create: `config/profile.php`, `app/Http/Resources/PhotoResource.php`, `app/Http/Resources/InterestResource.php`, `app/Http/Controllers/Api/V1/InterestController.php`
- Modify: `app/Http/Resources/UserResource.php`, `app/Http/Controllers/Api/V1/MeController.php`, `routes/api.php`
- Test: `tests/Feature/Api/MeTest.php` (extend), `tests/Feature/Api/InterestsTest.php`

**Interfaces:**
- Produces:
  - `UserResource`. Existing keys are unchanged: `id`, `phone`, `first_name`, `middle_name`, `last_name`, `status`, `onboarded`, `verified`. It adds:
    - `birthday` (`Y-m-d`|null), `age` (int|null), `zodiac_sign` (string|null);
    - `gender` (string|null), `interested_in` (list of strings);
    - `home_dzongkhag`, `purpose`, `qualification` (string|null each);
    - `languages` (list of strings, `[]` when null);
    - `bio` (string|null);
    - `interests` (a list of `InterestResource`);
    - `photos` (a list of `PhotoResource`, ordered by position).
  - `PhotoResource`: `id`, `url`, `position`, `status`, `rejection_reason`.
  - `InterestResource`: `id`, `name`.
  - `InterestController::index` returns all interests ordered by name.
  - `MeController::show` eager-loads `photos` and `interests`.

- [ ] **Step 1: Write the failing tests**
  - In `MeTest`:
    - `test_returns_full_profile`: a factory member with 2 interests and two photos: position 2 (approved), and position 1 (rejected, with a reason). Assert:
      - `data.birthday`, `data.age`, `data.zodiac_sign`, `data.gender`;
      - `data.interested_in` equals the values of the member's `interestedInGenders()`;
      - `data.home_dzongkhag`, `data.languages`;
      - `data.interests` has 2 items with `id` and `name`;
      - `data.photos.0.position` is 1, and `data.photos.0.status` is `rejected` with its `rejection_reason`;
      - `data.photos.1.url` equals that photo's `url`.
    - `test_returns_unfinished_member_without_errors`: a `unfinished()` member. Assert:
      - `data.gender`, `data.birthday`, `data.age` and `data.zodiac_sign` are null;
      - `data.languages`, `data.interested_in` and `data.photos` are `[]`;
      - `data.onboarded` is false.
  - `InterestsTest`:
    - `test_requires_token`: expects 401.
    - `test_lists_interests_by_name`: create `Music`, `Art` and `Chess`. Expect the names in `data` in the order Art, Chess, Music, each item with `id` and `name`.

- [ ] **Step 2:** Run them. Expect failures: missing keys, and route `interests.index` not defined.

- [ ] **Step 3: Implement**
  - Create `config/profile.php` with the values in Global Constraints, each with a one-line comment.
  - Create the two resources, then extend `UserResource`.
  - Add `Route::get('interests', [InterestController::class, 'index'])->name('interests.index')` to the authenticated group.
  - `MeController::show` calls `$request->user()->load(['photos', 'interests'])`.
  - Don't use `whenLoaded` for `photos` and `interests`: verify must return the same keys. On verify's single-member path, the relations lazy-load.

- [ ] **Step 4:** Run `php artisan test --compact tests/Feature/Api`. Expect PASS, including the existing `VerifyOtpTest`.

- [ ] **Step 5:** Run pint, then commit `feat: full member profile on /me and interest catalogue`.

### Task 2: Update the profile and the onboarding rule

**Files:**
- Create: `app/Http/Requests/Api/V1/UpdateProfileRequest.php`
- Modify: `app/Models/User.php`, `app/Http/Controllers/Api/V1/MeController.php`, `routes/api.php`
- Test: `tests/Feature/Api/UpdateProfileTest.php`, `tests/Feature/Models/UserTest.php` (extend)

**Interfaces:**
- Consumes: `UserResource` (Task 1) and `config('profile.*')`.
- Produces:
  - `User::isReadyForOnboarding(): bool`. It is true when all of these hold:
    - `first_name`, `birthday`, `gender`, `home_dzongkhag` and `purpose` are set;
    - at least one `interested_in_*` flag is true;
    - the member has at least one photo row (any status).
  - `User::completeOnboardingIfReady(): bool`.
    - It returns true only when this call set `onboarded_at`.
    - It returns false and does nothing when the member is already onboarded or not ready.
    - It writes with a conditional update `whereKey($id)->whereNull('onboarded_at')`, so two copies of the member set it only once.
    - It syncs `onboarded_at` onto the instance either way.
    - Callers invoke it on the locked, fresh member row. Task 4 calls it the same way after an upload.
  - `MeController::update(UpdateProfileRequest $request): UserResource`.

**Request rules.** Every field is `sometimes`, so partial updates work. Each field's rules:
- `first_name`: `required`, `string`, `max:50`.
- `middle_name`, `last_name`: `nullable`, `string`, `max:50`.
- `birthday`: `required`, `date_format:Y-m-d`, `before_or_equal:` today minus `minimum_age` years, `after:` today minus `maximum_age` years.
- `gender`: `required`, `Rule::enum(Gender::class)`.
- `interested_in`: `required`, `array`, `min:1`.
  - Each item `interested_in.*`: `distinct`, `Rule::enum(Gender::class)`.
- `home_dzongkhag`: `required`, `Rule::enum(Dzongkhag::class)`.
- `purpose`: `required`, `Rule::enum(Purpose::class)`.
- `qualification`: `nullable`, `Rule::enum(Qualification::class)`.
- `languages`: `array`.
  - Each item `languages.*`: `distinct`, `Rule::enum(Language::class)`.
- `interests`: `array`, `max:` `max_interests`.
  - Each item `interests.*`: `integer`, `distinct`, `exists:interests,id`.
- `bio`: `nullable`, `string`, `max:` `bio_max_length`.

Unknown keys (`phone`, `status`, `onboarded_at`, `email`, …) are ignored, because the controller only uses `validated()`.

**Controller behaviour.** Everything runs in one `DB::transaction`:
1. Lock and fetch the fresh member row.
2. Fill the scalar fields.
3. Map `interested_in` onto the three booleans: every gender not listed becomes false.
4. Store `languages` as given; an empty array is stored as `[]`.
5. Save.
6. Call `interests()->sync()`, but only when `interests` was sent.
7. Call `completeOnboardingIfReady()` on that row.

Then return a `UserResource` of the row, with `photos` and `interests` loaded.

- [ ] **Step 1: Write the failing tests**
  - In `UpdateProfileTest`:
    - `test_requires_token`: expects 401.
    - `test_partial_update_changes_only_sent_fields`: send only `{first_name: 'Karma'}` to a factory member. `first_name` changes; `last_name`, `gender` and `bio` are unchanged.
    - `test_updates_every_profile_field`: send every field. Assert:
      - the database row;
      - the three interest booleans for `interested_in: ['woman', 'nonbinary']`;
      - `languages`;
      - `interest_user` matches the sent ids exactly;
      - the response `data` reflects it all.
    - `test_omitting_interests_keeps_them`: the member's interests are untouched when the payload has no `interests` key. A later `interests: []` detaches them all.
    - `test_rejects_invalid_values`: a static provider yields a payload and the exact error key. Each case is a 422:
      - a birthday from an offset of 17 years → `birthday` (the test body computes the date);
      - `birthday: '01-02-1999'` → `birthday`;
      - `gender: 'robot'` → `gender`;
      - `interested_in: []` → `interested_in`;
      - `interested_in: ['man', 'man']` → whichever `interested_in.N` key `distinct` reports (run it once and pin it);
      - `home_dzongkhag: 'delhi'` → `home_dzongkhag`;
      - `languages: ['klingon']` → `languages.0`;
      - `interests: [999999]` → `interests.0`;
      - `interests: range(1, 11)` → `interests`;
      - a 501-character `bio` → `bio`;
      - `first_name: ''` → `first_name`.
    - `test_required_fields_cannot_be_cleared`: an onboarded member sends `gender: null`, `purpose: null`, `home_dzongkhag: null`, `birthday: null` and `interested_in: []`. Expect 422 errors on each key, and the row unchanged.
    - `test_protected_fields_are_ignored`: send `phone`, `status: 'banned'`, `onboarded_at: null`, `verified_at` and `email`. The response is 200 and those columns are unchanged.
    - `test_onboarding_completes_only_when_profile_and_photo_are_present`:
      - Call `$this->freezeSecond()`.
      - Start from an `unfinished()` member with one pending photo.
      - PUT every required field except `purpose`: `onboarded_at` stays null.
      - PUT `purpose`: `onboarded_at` equals `now()` and `data.onboarded` is true.
      - `travel(1)->day()`, then PUT `bio`: `onboarded_at` is unchanged.
    - `test_profile_without_photo_is_not_onboarded`: every required field is sent but there is no photo, so `onboarded_at` stays null.
  - In `UserTest`:
    - `test_complete_onboarding_if_ready_sets_once`:
      - Load a second, stale copy of a ready, unfinished member before the first call.
      - The first call returns true.
      - The stale copy's call returns false. This exercises the conditional update, not the early return.
      - `onboarded_at` in the database is unchanged.
    - `test_is_ready_for_onboarding_requires_each_field`: a static provider names each required field (plus `interested_in` flags and `photo`). The test body nulls that field, clears all three flags, or deletes the photo on an otherwise complete member. Expect false each time.

- [ ] **Step 2:** Run them. Expect FAIL: route `me.update` not defined.

- [ ] **Step 3:** Implement the request, `User::isReadyForOnboarding()`, `User::completeOnboardingIfReady()`, `MeController::update` and `Route::put('me', [MeController::class, 'update'])->name('me.update')`.

- [ ] **Step 4:** Run `php artisan test --compact tests/Feature/Api tests/Feature/Models/UserTest.php`. Expect PASS.

- [ ] **Step 5:** Run pint, then commit `feat: update member profile and complete onboarding`.

### Task 3: Preferences

**Files:**
- Create: `app/Http/Controllers/Api/V1/PreferencesController.php`, `app/Http/Requests/Api/V1/UpdatePreferencesRequest.php`, `app/Http/Resources/PreferencesResource.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/Api/PreferencesTest.php`

**Interfaces:**
- Produces:
  - `PreferencesResource` (wraps a `User`): `age_min`, `age_max`, `dzongkhags` (a list of strings).
  - Routes: `GET me/preferences` (`me.preferences.show`) and `PUT me/preferences` (`me.preferences.update`).

**Request rules.** All three fields are required, because PUT replaces the whole set:
- `age_min`: `required`, `integer`, `min:` `minimum_age`, `max:` `maximum_age`.
- `age_max`: `required`, `integer`, `gte:age_min`, `max:` `maximum_age`.
- `dzongkhags`: `required`, `array`, `min:1`.
  - Each item `dzongkhags.*`: `distinct`, `Rule::enum(Dzongkhag::class)`.

They map onto `preferred_age_min`, `preferred_age_max` and `preferred_dzongkhags`. Preferences have defaults and are not part of onboarding, so no lock or onboarding call is needed.

- [ ] **Step 1: Write the failing tests** (`PreferencesTest`)
  - `test_requires_token`: both routes return 401.
  - `test_new_member_gets_defaults`: a fresh `unfinished()` member. GET returns `data` `{age_min: 18, age_max: 40, dzongkhags: ['thimphu']}`.
  - `test_replaces_preferences`: PUT `{age_min: 25, age_max: 35, dzongkhags: ['paro', 'haa']}`. Expect 200 with the same `data`, and the database row updated.
  - `test_equal_min_and_max_is_allowed`: 30/30 is accepted.
  - `test_rejects_invalid_preferences`: a static provider yields a payload and the exact error key. Each case is a 422:
    - `age_min` 17 → `age_min`;
    - `age_max` lower than `age_min` → `age_max`;
    - `age_max` 101 → `age_max`;
    - `dzongkhags: []` → `dzongkhags`;
    - `dzongkhags: ['paro', 'paro']` → whichever `dzongkhags.N` key `distinct` reports (pin it);
    - `dzongkhags: ['delhi']` → `dzongkhags.0`;
    - a missing `age_min` → `age_min`;
    - `age_min: 'twenty'` → `age_min`.
  - `test_rejected_update_changes_nothing`: after a 422, the preference columns are unchanged.

- [ ] **Step 2:** Run them. Expect FAIL: the routes are not defined.

- [ ] **Step 3:** Implement the request, resource, controller (`show`, `update`) and routes.

- [ ] **Step 4:** Run `php artisan test --compact tests/Feature/Api/PreferencesTest.php`. Expect PASS.

- [ ] **Step 5:** Run pint, then commit `feat: member match preferences`.

### Task 4: Photo upload and delete

**Files:**
- Create: `app/Http/Controllers/Api/V1/PhotoController.php`, `app/Http/Requests/Api/V1/StorePhotoRequest.php`. Limit and decode errors are `ValidationException::withMessages(['photo' => …])`; there is no new exception class.
- Modify: `app/Models/Photo.php`, `routes/api.php`, `README.md`, `docs/superpowers/plans/2026-11-30-mvp-data-and-staff-panel.md`
- Test: `tests/Feature/Api/PhotosTest.php`

**Interfaces:**
- Consumes: `User::completeOnboardingIfReady()` (Task 2) and `PhotoResource` (Task 1).
- Produces:
  - `Photo::storeUpload(User $member, UploadedFile $file): Photo`, a static method that:
    1. Checks the count cheaply: if the member already has `max_photos` photos, it throws the 422 below before decoding anything.
    2. Re-encodes the image (see below) and writes it to the `public` disk at `photos/{user_id}/{uuid}.jpg`.
    3. Inside a `DB::transaction` that locks the member row:
       - re-counts the photos; if at `max_photos`, it throws `ValidationException::withMessages(['photo' => 'You can have at most 6 photos.'])`, taking the number from config;
       - creates the row with `forceFill`: `user_id`, `path`, `position` (the current max position + 1, or 1 for a first photo) and status `pending`;
       - calls `refresh()` on the photo;
       - calls `completeOnboardingIfReady()` on the locked member.
    4. If anything after the write throws, it deletes the file and rethrows.
  - `Photo::removeFromProfile(User $member): void` (instance method). Inside a `DB::transaction` that locks the member row:
    - if the locked member is onboarded and this is their only photo, it throws `ValidationException::withMessages(['photo' => 'Add another photo before removing your last one.'])`;
    - otherwise it deletes the row and decrements `position` on the member's photos above it, so positions stay compact at 1..n. The `position` column is an `unsignedTinyInteger`, so ever-growing positions would eventually overflow it.
  - A `deleted` model event in `Photo::booted()` removes the file from the `public` disk, unless the path is an absolute URL (seed data). It does not run on a database cascade, such as deleting a member.
  - Routes:
    - `POST me/photos` (`me.photos.store`) returns 201 with a `PhotoResource`.
    - `DELETE me/photos/{photo}` (`me.photos.destroy`, `->whereNumber('photo')`) returns 204.
  - `PhotoController::destroy(Request $request, int $photo)` does not type-hint `Photo`, so there is no implicit binding. It calls `$request->user()->photos()->findOrFail($photo)->removeFromProfile($request->user())`, so another member's photo gives 404.

**Image normalisation.** This is the algorithm the tests pin, written as private static helpers on `Photo`:
1. Decode with `@imagecreatefromstring(...)`. The `@` matters: GD warns on truncated data, which Laravel turns into a 500. If it returns false, throw a 422 on `photo`: "This image could not be read."
2. If the longest side exceeds `photo_stored_max_side`, scale down proportionally with `imagescale`. Scaling before rotating keeps peak memory near one full-size decode.
3. If the source is a JPEG and `@exif_read_data` reports `Orientation` 3, 6 or 8, rotate the image upright with `imagerotate`. GD rotates counter-clockwise, so the angles are:
   - Orientation 6 ("rotate 90° clockwise to view"): `imagerotate($image, -90, 0)`;
   - Orientation 8: 90;
   - Orientation 3: 180.
4. Copy onto a white truecolor canvas of the same size, so PNG and WebP transparency becomes white.
5. Encode with `imagejpeg` at `photo_jpeg_quality`, then `Storage::disk('public')->put()`. Do not call `imagedestroy()`: it is deprecated in PHP 8.5.

**Request rules:**
- `photo`: `required`, `file`, `mimes:jpg,jpeg,png,webp`, `max:` `photo_max_kilobytes`;
- also `dimensions:min_width={min},min_height={min},max_width={max},max_height={max}`, using `photo_min_side` and `photo_max_side`.

- [ ] **Step 1: Write the failing tests** (`PhotosTest`, with `Storage::fake('public')` in `setUp`)
  - `test_requires_token`: both routes return 401.
  - `test_uploads_photo_as_pending`:
    - Upload `UploadedFile::fake()->image('me.png', 800, 1000)`. Expect 201.
    - The response has `data.status` `pending`, `data.position` 1, and `data.url` ending in `.jpg`.
    - Exactly one file exists under `photos/{id}/`, and its bytes start with `\xFF\xD8`.
  - `test_positions_stay_compact`:
    - Three uploads get positions 1, 2 and 3.
    - Deleting position 1 leaves positions 1 and 2: the old 2 and 3, in order.
    - The next upload gets 3.
  - `test_large_photo_is_scaled_down`: a 3000×2000 upload is stored at 1600×1067, ±1 px (use `getimagesizefromstring`).
  - `test_upload_strips_metadata_and_applies_orientation`:
    - Build an 800×600 white truecolor JPEG with GD, with its top-left 100×100 painted pure red.
    - Splice an APP1 Exif segment in right after the SOI marker: a little-endian TIFF header and one IFD0 entry, tag `0x0112` Orientation, type SHORT, value 6.
    - Do this in a private helper `jpegWithOrientation(int $orientation): string` that returns the bytes. Upload them with `UploadedFile::fake()->createWithContent('side.jpg', $bytes)`.
    - Expect a 600×800 stored image.
    - The pixel near (590, 10) is red-dominant (red > 200, green < 80; JPEG is lossy), because Orientation 6 moves the top-left corner to the top-right.
    - The stored bytes do not contain `"Exif\0\0"`.
  - `test_png_transparency_becomes_white`: a fully transparent 500×500 PNG (GD with `imagesavealpha`) is stored with a near-white centre pixel.
  - `test_rejects_invalid_uploads`: a static provider of closures builds each file. Each case is a 422 on `photo`:
    - no file;
    - a PDF: `UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')`;
    - a 300×300 image;
    - a 5000×1000 image;
    - `image('big.jpg', 800, 800)->size(9000)`;
    - `createWithContent('x.jpg', 'not an image')`.
  - `test_truncated_image_is_refused_not_crashed`: upload the first 60 bytes of a real 800×800 PNG (built with GD) as `cut.png`. Expect a 422 on `photo`.
    - If the response carries the decoder message "This image could not be read.", assert it.
    - If an earlier rule refuses the file instead, assert only the 422 and say so in the report.
  - `test_seventh_photo_is_refused_and_leaves_no_file`:
    - Create 6 factory photos for the member.
    - Upload a 7th. Expect 422 on `photo`.
    - The count stays 6, and `Storage::disk('public')->allFiles()` is empty.
  - `test_first_photo_can_complete_onboarding`: a member with every required field but no photo. The upload sets `onboarded_at`.
  - `test_deletes_own_photo_and_its_file`: upload, then DELETE. Expect 204, the row gone and the file gone.
  - `test_cannot_delete_another_members_photo`: expect 404, and the row and file both remain.
  - `test_cannot_delete_last_photo_once_onboarded`:
    - An onboarded member with exactly 1 photo gets 422 on `photo`, and the photo remains.
    - An `unfinished()` member with 1 photo may delete it (204).
  - `test_deleting_a_photo_with_a_url_path_keeps_storage_untouched`: a factory photo with an `https://` path is deleted without error.

- [ ] **Step 2:** Run them. Expect FAIL: the routes are not defined.

- [ ] **Step 3:** Implement the request, `Photo::storeUpload`, `Photo::removeFromProfile`, the helpers, the `deleted` hook, the controller (`store`, `destroy`) and the routes.

- [ ] **Step 4: Update the docs**
  - In the README "API (v1)" table, add the new routes:
    - `PUT /me`: partial; only sent fields change.
    - `GET/PUT /me/preferences`: PUT replaces all three fields.
    - `POST /me/photos`: multipart field `photo`; jpg/png/webp, 400–4096 px a side, at most 8 MB; re-encoded to JPEG without metadata.
    - `DELETE /me/photos/{id}`.
    - `GET /interests`.
  - Add these README bullets:
    - **Onboarding rule.** It needs first name, birthday, gender, who they're interested in, home dzongkhag, purpose and one photo of any status. Once set, it never clears. The app must add a home-dzongkhag screen, which the design lacks.
    - **Photo URLs.** Photos are public URLs on the `public` disk, under unguessable names. Pending and rejected files stay reachable until deleted. `php artisan storage:link` is needed, and production storage is still open.
    - **Client resizing.** The client must resize photos to about 1600 px before uploading, because full-size phone photos exceed 4096 px and are refused.
    - **Server extensions.** The server needs GD (JPEG, PNG, WebP) and `exif`.
    - **Deleting members.** Deleting a member must also delete their photo files; the database cascade does not.
    - **Owner-only resources.** `UserResource` and `PhotoResource` are for the owner only.
  - In the MVP plan, mark roadmap step 4 done, the same way step 3 was marked. In step 5, add: "the deck must require an approved photo (onboarding only needs a pending one); use a separate public profile resource".

- [ ] **Step 5:** Run `php artisan test --compact`. Expect PASS for the full suite.

- [ ] **Step 6:** Run pint, then commit `feat: member photo upload and delete`.
