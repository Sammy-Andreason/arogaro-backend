<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\Language;
use App\Enums\MessageType;
use App\Enums\PhotoStatus;
use App\Enums\Purpose;
use App\Enums\Qualification;
use App\Enums\ReportReason;
use App\Enums\SwipeAction;
use App\Enums\ZodiacSign;
use App\Exceptions\ConversationUnavailable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;
use LogicException;
use Throwable;

/**
 * An AroGaro member: someone who signs in to the mobile app with their phone.
 *
 * Staff who use the panel are {@see Admin} records, not users.
 */
#[Fillable([
    'email',
    'first_name',
    'middle_name',
    'last_name',
    'birthday',
    'gender',
    'interested_in_men',
    'interested_in_women',
    'interested_in_nonbinary',
    'home_dzongkhag',
    'purpose',
    'qualification',
    'languages',
    'bio',
    'preferred_age_min',
    'preferred_age_max',
    'preferred_dzongkhags',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * New members start active, looking for 18–40 year olds in Thimphu. Mirrors the migration defaults so unsaved models agree with the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => AccountStatus::Active->value,
        'preferred_age_min' => 18,
        'preferred_age_max' => 40,
        'preferred_dzongkhags' => '["'.Dzongkhag::Thimphu->value.'"]',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'birthday' => 'date',
            'gender' => Gender::class,
            'interested_in_men' => 'boolean',
            'interested_in_women' => 'boolean',
            'interested_in_nonbinary' => 'boolean',
            'home_dzongkhag' => Dzongkhag::class,
            'purpose' => Purpose::class,
            'qualification' => Qualification::class,
            'languages' => AsEnumCollection::of(Language::class),
            'preferred_age_min' => 'integer',
            'preferred_age_max' => 'integer',
            'preferred_dzongkhags' => AsEnumCollection::of(Dzongkhag::class),
            'status' => AccountStatus::class,
            'onboarded_at' => 'datetime',
            'verified_at' => 'datetime',
            'last_active_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('position');
    }

    /**
     * Photos that passed moderation, in display order. Only these are shown to other members.
     *
     * @return HasMany<Photo, $this>
     */
    public function approvedPhotos(): HasMany
    {
        return $this->photos()->where('status', PhotoStatus::Approved);
    }

    /**
     * The approved photo with the lowest position, shown on cards and lists.
     *
     * @return HasOne<Photo, $this>
     */
    public function primaryPhoto(): HasOne
    {
        return $this->hasOne(Photo::class)->ofMany(
            ['position' => 'min'],
            fn (Builder $query) => $query->where('status', PhotoStatus::Approved),
        );
    }

    /**
     * @return BelongsToMany<Interest, $this>
     */
    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Interest::class);
    }

    /**
     * Likes and passes this user has given.
     *
     * @return HasMany<Swipe, $this>
     */
    public function swipesGiven(): HasMany
    {
        return $this->hasMany(Swipe::class, 'swiper_id');
    }

    /**
     * Likes and passes other users have given this user.
     *
     * @return HasMany<Swipe, $this>
     */
    public function swipesReceived(): HasMany
    {
        return $this->hasMany(Swipe::class, 'target_id');
    }

    /**
     * @return HasMany<Block, $this>
     */
    public function blocksGiven(): HasMany
    {
        return $this->hasMany(Block::class, 'blocker_id');
    }

    /**
     * @return HasMany<Block, $this>
     */
    public function blocksReceived(): HasMany
    {
        return $this->hasMany(Block::class, 'blocked_id');
    }

    /**
     * @return HasMany<Report, $this>
     */
    public function reportsFiled(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    /**
     * @return HasMany<Report, $this>
     */
    public function reportsAgainst(): HasMany
    {
        return $this->hasMany(Report::class, 'reported_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messagesSent(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /**
     * Members who can appear in someone's deck: active and finished sign-up.
     */
    #[Scope]
    protected function discoverable(Builder $query): void
    {
        $query->where('status', AccountStatus::Active)->whereNotNull('onboarded_at');
    }

    /**
     * Stage 1 of the deck: the members this viewer may be shown. Throws for a viewer who is not onboarded. Every preference must
     * match both ways, and nobody the viewer already swiped on or has a block with (either way) appears.
     */
    #[Scope]
    protected function inDeckOf(Builder $query, User $viewer): void
    {
        if (! $viewer->isOnboarded()) {
            throw new LogicException('The deck needs an onboarded viewer.');
        }

        $viewerAge = $viewer->age;
        $viewerGenderColumn = $viewer->gender->interestColumn();

        $query->discoverable()
            ->whereKeyNot($viewer->id)
            ->whereHas('approvedPhotos')
            ->whereIn('gender', collect($viewer->interestedInGenders())->pluck('value')->all())
            ->where($viewerGenderColumn, true)
            ->where('birthday', '<=', today()->subYearsNoOverflow($viewer->preferred_age_min))
            ->where('birthday', '>', today()->subYearsNoOverflow($viewer->preferred_age_max + 1))
            ->where('preferred_age_min', '<=', $viewerAge)
            ->where('preferred_age_max', '>=', $viewerAge)
            ->whereIn('home_dzongkhag', $viewer->preferred_dzongkhags?->pluck('value')->all() ?? [])
            ->whereDoesntHave('swipesReceived', fn (Builder $swipes) => $swipes->where('swiper_id', $viewer->id))
            ->whereDoesntHave('blocksReceived', fn (Builder $blocks) => $blocks->where('blocker_id', $viewer->id))
            ->whereDoesntHave('blocksGiven', fn (Builder $blocks) => $blocks->where('blocked_id', $viewer->id));
    }

    /**
     * Like or pass on a member. The first swipe on a member is final: a repeat returns the stored swipe, whatever action
     * it sends, and writes nothing. A like that answers the target's like creates the pair's match. `match` is the
     * pair's visible match, or null when there is none or it is hidden.
     *
     * Both members' rows are locked in id order before anything is re-read, so two members liking each other at the
     * same moment still get their match. This relies on READ COMMITTED (the Postgres default) or MySQL's default
     * REPEATABLE READ; stricter Postgres isolation levels would break it.
     *
     * @return array{swipe: Swipe, match: ?UserMatch, created: bool, target: User}
     *
     * @throws ValidationException when the target is not in this member's deck
     */
    public function swipeOn(int $targetId, SwipeAction $action): array
    {
        $existing = $this->swipesGiven()->with('target')->where('target_id', $targetId)->first();

        if ($existing !== null) {
            return $this->repeatedSwipe($existing, $existing->target);
        }

        $this->ensureInDeck($targetId);

        return DB::transaction(function () use ($targetId, $action): array {
            $members = $this->lockPairWith($targetId, 'target_id');
            $target = $members->find($targetId);
            $existing = $this->swipesGiven()->where('target_id', $targetId)->first();

            if ($existing !== null) {
                return $this->repeatedSwipe($existing, $target);
            }

            $this->ensureInDeck($targetId);

            $swipe = $this->swipesGiven()->createOrFirst(['target_id' => $targetId], ['action' => $action]);
            $created = $swipe->wasRecentlyCreated;

            $match = null;

            if ($created && $action === SwipeAction::Like) {
                $theyLikedThisMember = $target->swipesGiven()
                    ->where('target_id', $this->id)
                    ->where('action', SwipeAction::Like)
                    ->exists();

                if ($theyLikedThisMember) {
                    $match = UserMatch::between($this, $target);
                }
            }

            return ['swipe' => $swipe, 'match' => $match, 'created' => $created, 'target' => $target];
        }, 3);
    }

    /**
     * Hide a member from this member, and this member from them: both disappear from each other's deck and matches
     * (see {@see inDeckOf()} and {@see UserMatch::visibleTo()}); nothing is deleted. Blocking again returns the stored
     * block. Any existing member can be blocked, whatever their status or visibility.
     *
     * @throws ValidationException when the member is this member or does not exist
     */
    public function block(int $memberId): Block
    {
        if ($memberId === $this->id) {
            throw ValidationException::withMessages(['member_id' => "You can't block yourself."]);
        }

        return DB::transaction(function () use ($memberId): Block {
            $this->lockPairWith($memberId);

            return $this->recordBlock($memberId);
        }, 3);
    }

    /**
     * Store the block, or return the existing one. The caller holds the pair lock inside its transaction.
     */
    private function recordBlock(int $memberId): Block
    {
        return $this->blocksGiven()->firstOrCreate(['blocked_id' => $memberId]);
    }

    /**
     * File a report about a member, optionally blocking them in the same transaction. While this member has an open
     * report on that member with the same reason, that report is returned (check `wasRecentlyCreated`) and nothing is
     * written, so staff see no duplicates; a different reason, or a resolved earlier report, creates a new one. Any
     * existing member can be reported, whatever their status or visibility.
     *
     * @throws ValidationException when the member is this member or does not exist
     */
    public function report(int $memberId, ReportReason $reason, ?string $details, bool $alsoBlock = false): Report
    {
        if ($memberId === $this->id) {
            throw ValidationException::withMessages(['member_id' => "You can't report yourself."]);
        }

        return DB::transaction(function () use ($memberId, $reason, $details, $alsoBlock): Report {
            $this->lockPairWith($memberId);

            $report = $this->reportsFiled()->open()->where('reported_id', $memberId)->where('reason', $reason)->first()
                ?? $this->reportsFiled()->create(['reported_id' => $memberId, 'reason' => $reason, 'details' => $details]);

            if ($alsoBlock) {
                $this->recordBlock($memberId);
            }

            return $report;
        }, 3);
    }

    /**
     * Send a message to the other member of a match. A repeated `clientId` (a retry) returns the message stored the
     * first time, with `wasRecentlyCreated` false, and writes nothing. Without a `clientId` every call inserts, because
     * null never collides in the unique index.
     *
     * Text needs a body; an image needs a file; a voice note needs a file and a duration. Only text keeps a body and only
     * a voice note keeps a duration. The file is stored before the insert and deleted again when the insert fails or
     * finds an earlier message with the same `clientId`, so no file outlives its row.
     *
     * The insert is not wrapped in a transaction: a unique violation inside one aborts it on Postgres, and the
     * re-read of the first message would then fail.
     *
     * @throws ConversationUnavailable when the match is not visible to this member
     * @throws ValidationException when the content the type needs is missing, the image cannot be read, or the
     *                             `clientId` was already used for a message in another match
     */
    public function sendMessage(
        UserMatch $match,
        MessageType $type,
        ?string $body = null,
        ?UploadedFile $file = null,
        ?int $duration = null,
        ?string $clientId = null,
    ): Message {
        if (! UserMatch::visibleTo($this)->whereKey($match->id)->exists()) {
            throw new ConversationUnavailable;
        }

        $this->ensureMessageHasContent($type, $body, $file, $duration);

        $mediaPath = $type === MessageType::Text ? null : Message::storeMedia($match, $type, $file);

        try {
            $message = $this->messagesSent()->createOrFirst(['client_id' => $clientId], [
                'match_id' => $match->id,
                'type' => $type,
                'body' => $type === MessageType::Text ? $body : null,
                'media_path' => $mediaPath,
                'duration' => $type === MessageType::Voice ? $duration : null,
            ]);
        } catch (Throwable $exception) {
            $this->deleteUnusedMedia($mediaPath);

            throw $exception;
        }

        if (! $message->wasRecentlyCreated) {
            $this->deleteUnusedMedia($mediaPath);
        }

        if ($message->match_id !== $match->id) {
            throw ValidationException::withMessages(['client_id' => 'This message was already sent in another conversation.']);
        }

        return $message;
    }

    /**
     * @throws ValidationException when the type's body, file or duration is missing
     */
    private function ensureMessageHasContent(MessageType $type, ?string $body, ?UploadedFile $file, ?int $duration): void
    {
        $missing = match ($type) {
            MessageType::Text => $body === null || trim($body) === '' ? ['body' => 'Write a message first.'] : [],
            MessageType::Image => $file === null ? ['image' => 'Choose a photo to send.'] : [],
            MessageType::Voice => array_filter([
                'voice' => $file === null ? 'Record a voice note first.' : null,
                'duration' => $duration === null ? 'Record a voice note first.' : null,
            ]),
        };

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }

    private function deleteUnusedMedia(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * Lock this member's row and another member's row, in id order (the same order for every writer, so pairs
     * serialise without deadlocking). Must be called inside a transaction; SQLite ignores the lock.
     *
     * @param  string  $field  the request field a missing member is reported on
     * @return Collection<int, User>
     *
     * @throws ValidationException when the other member does not exist
     */
    private function lockPairWith(int $memberId, string $field = 'member_id'): Collection
    {
        $members = static::whereKey([$this->id, $memberId])->orderBy('id')->lockForUpdate()->get();

        if ($members->count() < 2) {
            throw $this->unavailableMember($field);
        }

        return $members;
    }

    /**
     * @return array{swipe: Swipe, match: ?UserMatch, created: false, target: User}
     */
    private function repeatedSwipe(Swipe $swipe, User $target): array
    {
        $match = $swipe->action === SwipeAction::Like ? $this->visibleMatchWith($target->id) : null;

        return ['swipe' => $swipe, 'match' => $match, 'created' => false, 'target' => $target];
    }

    private function visibleMatchWith(int $memberId): ?UserMatch
    {
        return UserMatch::visibleTo($this)->forPair($this->id, $memberId)->first();
    }

    /**
     * @throws ValidationException
     */
    private function ensureInDeck(int $targetId): void
    {
        if (! static::query()->inDeckOf($this)->whereKey($targetId)->exists()) {
            throw $this->unavailableMember('target_id');
        }
    }

    private function unavailableMember(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => "This member isn't available."]);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
    }

    /**
     * @return Attribute<int|null, never>
     */
    protected function age(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->birthday?->age);
    }

    /**
     * @return Attribute<ZodiacSign|null, never>
     */
    protected function zodiacSign(): Attribute
    {
        return Attribute::get(fn (): ?ZodiacSign => $this->birthday ? ZodiacSign::fromBirthday($this->birthday) : null);
    }

    /**
     * The genders this member wants to see.
     *
     * @return list<Gender>
     */
    public function interestedInGenders(): array
    {
        return array_values(array_filter(
            Gender::cases(),
            fn (Gender $gender): bool => (bool) $this->{$gender->interestColumn()},
        ));
    }

    /**
     * Set the genders this member wants to see; every gender not listed is cleared. The counterpart of
     * {@see interestedInGenders()}.
     *
     * @param  list<Gender>  $genders
     */
    public function setInterestedInGenders(array $genders): static
    {
        foreach (Gender::cases() as $gender) {
            $this->{$gender->interestColumn()} = in_array($gender, $genders, true);
        }

        return $this;
    }

    /**
     * Save the profile fields that were sent (validated API input), sync interests only when they were sent, and
     * finish onboarding if the profile is now complete. Runs on a locked fresh copy, which it returns.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(array $data): static
    {
        return DB::transaction(function () use ($data): static {
            $member = $this->lockForWrite();

            $member->fill(Arr::except($data, ['interested_in', 'interests']));

            if (array_key_exists('interested_in', $data)) {
                $member->setInterestedInGenders(array_map(Gender::from(...), $data['interested_in']));
            }

            $member->save();

            if (array_key_exists('interests', $data)) {
                $member->interests()->sync($data['interests']);
            }

            $member->completeOnboardingIfReady();

            return $member;
        });
    }

    /**
     * This member's deck, best match first: the `matching.candidate_pool` most recently active members who pass
     * {@see inDeckOf()} (never-active last), each with its `match_score` attribute set. The ranking is recomputed on every call.
     *
     * @param  array<string, int>  $weights  points per signal, as returned by `Setting::matchWeights()`
     * @return Collection<int, User>
     */
    public function rankedDeck(array $weights): Collection
    {
        $this->loadMissing('interests');

        return static::query()->inDeckOf($this)
            ->orderByRaw('case when last_active_at is null then 1 else 0 end')
            ->orderByDesc('last_active_at')
            ->orderBy('id')
            ->limit(config('matching.candidate_pool'))
            ->with('interests')
            ->get()
            ->each(fn (User $candidate) => $candidate->setAttribute('match_score', $this->matchScoreFor($candidate, $weights)))
            ->sortByDesc('match_score')
            ->values();
    }

    /**
     * How well a candidate suits this member, from 0 to 100: the weighted sum of the signals plus the small boosts.
     * Callers load `interests` on both members first, so scoring a whole pool costs no queries.
     *
     * @param  array<string, int>  $weights  points per signal, as returned by `Setting::matchWeights()`
     */
    public function matchScoreFor(User $candidate, array $weights): int
    {
        $sum = $weights['purpose'] * $this->purposeFit($candidate)
            + $weights['interests'] * $this->interestsFit($candidate)
            + $weights['language'] * $this->languageFit($candidate)
            + $weights['dzongkhag'] * $this->dzongkhagFit($candidate)
            + $weights['age'] * $this->ageFit($candidate)
            + $weights['qualification'] * $this->qualificationFit($candidate);

        if ($candidate->last_active_at?->gte(now()->subDays(config('matching.boosts.recently_active_days')))) {
            $sum += config('matching.boosts.recently_active');
        }

        if ($candidate->isVerified()) {
            $sum += config('matching.boosts.verified');
        }

        return min(100, (int) round($sum));
    }

    private function purposeFit(User $candidate): float
    {
        if ($this->purpose !== null && $this->purpose === $candidate->purpose) {
            return 1.0;
        }

        return $this->purpose === Purpose::OpenToChat || $candidate->purpose === Purpose::OpenToChat ? 0.5 : 0.0;
    }

    private function interestsFit(User $candidate): float
    {
        $mine = $this->interests->modelKeys();
        $theirs = $candidate->interests->modelKeys();
        $union = count(array_unique([...$mine, ...$theirs]));

        return $union === 0 ? 0.0 : count(array_intersect($mine, $theirs)) / $union;
    }

    private function languageFit(User $candidate): float
    {
        $mine = $this->languageValues();
        $theirs = $candidate->languageValues();

        return array_intersect($mine, $theirs) === [] ? 0.0 : 1.0;
    }

    private function dzongkhagFit(User $candidate): float
    {
        return $this->home_dzongkhag !== null && $this->home_dzongkhag === $candidate->home_dzongkhag ? 1.0 : 0.0;
    }

    /**
     * Full points at the middle of this member's preferred age range, tapering to half points at either edge.
     */
    private function ageFit(User $candidate): float
    {
        if ($candidate->age === null || $this->preferred_age_min === null || $this->preferred_age_max === null) {
            return 0.0;
        }

        $half = ($this->preferred_age_max - $this->preferred_age_min) / 2;

        if ($half <= 0) {
            return 1.0;
        }

        $middle = ($this->preferred_age_min + $this->preferred_age_max) / 2;

        return max(0.0, 1 - 0.5 * abs($candidate->age - $middle) / $half);
    }

    private function qualificationFit(User $candidate): float
    {
        if ($this->qualification === null || $candidate->qualification === null) {
            return 0.0;
        }

        return match (abs($this->qualification->level() - $candidate->qualification->level())) {
            0 => 1.0,
            1 => 0.5,
            default => 0.0,
        };
    }

    /**
     * The member's languages as their backing values; empty when none are set.
     *
     * @return list<string>
     */
    public function languageValues(): array
    {
        return $this->languages?->pluck('value')->all() ?? [];
    }

    /**
     * Whether this member has blocked the given member.
     */
    public function hasBlocked(int $memberId): bool
    {
        return $this->blocksGiven()->where('blocked_id', $memberId)->exists();
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * Find or create the member who owns a phone that has just passed a one-time code, and mark the phone verified.
     * Safe against two sign-ins creating the same member at once.
     */
    public static function signInWithVerifiedPhone(string $phone): static
    {
        $member = static::unguarded(
            fn () => static::createOrFirst(['phone' => $phone], ['phone_verified_at' => now()]),
        );

        if ($member->phone_verified_at === null) {
            $member->forceFill(['phone_verified_at' => now()])->save();
        }

        return $member;
    }

    /**
     * A fresh copy of this member with its row locked until the surrounding transaction ends. Must be called inside a
     * transaction; SQLite ignores the lock.
     */
    public function lockForWrite(): static
    {
        return static::whereKey($this->id)->lockForUpdate()->firstOrFail();
    }

    public function isOnboarded(): bool
    {
        return $this->onboarded_at !== null;
    }

    /**
     * Whether sign-up is complete: the required profile fields, at least one interested-in gender and at least one
     * photo of any status. Call it on a fresh, locked copy of the member so the photo check cannot go stale.
     */
    public function isReadyForOnboarding(): bool
    {
        return $this->first_name !== null
            && $this->birthday !== null
            && $this->gender !== null
            && $this->home_dzongkhag !== null
            && $this->purpose !== null
            && $this->interestedInGenders() !== []
            && $this->photos()->exists();
    }

    /**
     * Stamp the member as onboarded when sign-up is complete. The stamp is a conditional update, so two copies of the
     * same member set it only once; a copy that loses that race re-reads the stored value.
     *
     * @return bool True only when this call set `onboarded_at`.
     */
    public function completeOnboardingIfReady(): bool
    {
        if ($this->isOnboarded() || ! $this->isReadyForOnboarding()) {
            return false;
        }

        $now = now();
        $updated = static::whereKey($this->id)->whereNull('onboarded_at')->update(['onboarded_at' => $now]);
        $onboardedAt = $updated > 0 ? $now : static::whereKey($this->id)->value('onboarded_at');

        $this->forceFill(['onboarded_at' => $onboardedAt])->syncOriginalAttribute('onboarded_at');

        return $updated > 0;
    }

    public function markVerified(): void
    {
        $this->forceFill(['verified_at' => now()])->save();
    }

    public function revokeVerification(): void
    {
        $this->forceFill(['verified_at' => null])->save();
    }

    /**
     * Move the member to an account status. A ban outranks a suspension, so suspending a banned member is a no-op
     * (staff reactivate first if they really mean it). The guard runs in the database, so a stale copy of the member
     * cannot downgrade a ban made elsewhere. The status attribute is synced with the database either way.
     *
     * Whenever the synced status is not active, all of the member's API tokens are deleted. That includes the refused
     * path, so a banned member whose stale copy tries to suspend still loses their tokens.
     *
     * @return bool False when the guard refused the change.
     */
    public function changeStatus(AccountStatus $status): bool
    {
        $updated = static::whereKey($this->id)
            ->when($status === AccountStatus::Suspended, fn (Builder $query) => $query->where('status', '!=', AccountStatus::Banned))
            ->update(['status' => $status]);

        $this->forceFill(['status' => static::whereKey($this->id)->value('status')])->syncOriginalAttribute('status');

        if ($this->status !== AccountStatus::Active) {
            $this->tokens()->delete();
        }

        return $updated > 0;
    }
}
