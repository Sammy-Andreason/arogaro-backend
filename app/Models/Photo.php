<?php

namespace App\Models;

use App\Enums\PhotoStatus;
use App\Support\ImageReencoder;
use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * A member's profile photo, which staff approve or reject before it is shown.
 */
#[Fillable(['path', 'position'])]
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PhotoStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Remove the stored file once the photo row's deletion commits (at once outside a transaction). A database cascade
     * (deleting the member) skips this.
     */
    protected static function booted(): void
    {
        static::deleted(function (self $photo): void {
            if (! $photo->isRemote()) {
                DB::afterCommit(fn (): bool => Storage::disk('public')->delete($photo->path));
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', PhotoStatus::Pending);
    }

    /**
     * Absolute URLs (seed data) are returned as-is; stored paths resolve against the public disk.
     *
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => $this->isRemote()
            ? $this->path
            : Storage::disk('public')->url($this->path));
    }

    /**
     * Whether the path is an absolute URL (seed data) rather than a file on the public disk.
     */
    public function isRemote(): bool
    {
        return str_starts_with($this->path, 'http');
    }

    /**
     * Re-encode an upload as a metadata-free JPEG, store it, and add it to the member's profile as a pending photo.
     *
     * @throws ValidationException When the member already has the most photos allowed, or the image cannot be read.
     */
    public static function storeUpload(User $member, UploadedFile $file): self
    {
        self::ensureRoomForAnotherPhoto($member);

        $path = "photos/{$member->id}/".Str::uuid().'.jpg';

        if (! Storage::disk('public')->put($path, ImageReencoder::toJpeg(
            $file,
            config('profile.photo_stored_max_side'),
            config('profile.photo_jpeg_quality'),
            'photo',
            config('profile.photo_max_side') ** 2,
        ))) {
            throw new RuntimeException('The photo could not be stored.');
        }

        try {
            return DB::transaction(function () use ($member, $path): self {
                $lockedMember = $member->lockForWrite();

                self::ensureRoomForAnotherPhoto($lockedMember);

                $photo = (new static)->forceFill([
                    'user_id' => $lockedMember->id,
                    'path' => $path,
                    'position' => (int) $lockedMember->photos()->reorder()->max('position') + 1,
                    'status' => PhotoStatus::Pending,
                ]);
                $photo->save();

                $lockedMember->completeOnboardingIfReady();
                $member->forceFill(['onboarded_at' => $lockedMember->onboarded_at])->syncOriginalAttribute('onboarded_at');

                return $photo;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }
    }

    /**
     * Delete this photo and close the gap so its owner's positions stay 1..n. An onboarded member must keep one photo.
     * The photo is re-read under the owner's row lock, so a repeated or concurrent removal finds nothing to delete.
     *
     * @throws ValidationException When this is an onboarded member's only photo.
     * @throws ModelNotFoundException When the photo has already been removed.
     */
    public function removeFromProfile(): void
    {
        DB::transaction(function (): void {
            $owner = $this->user->lockForWrite();
            $photo = $owner->photos()->lockForUpdate()->findOrFail($this->id);

            if ($owner->isOnboarded() && $owner->photos()->whereKeyNot($photo->id)->doesntExist()) {
                throw ValidationException::withMessages(['photo' => 'Add another photo before removing your last one.']);
            }

            $photo->delete();

            $owner->photos()->where('position', '>', $photo->position)->decrement('position');
        });
    }

    public function approve(Admin $admin): void
    {
        $this->recordReview($admin, PhotoStatus::Approved);
    }

    public function reject(Admin $admin, string $reason): void
    {
        $this->recordReview($admin, PhotoStatus::Rejected, $reason);
    }

    /**
     * @throws ValidationException When the member already has the most photos allowed.
     */
    private static function ensureRoomForAnotherPhoto(User $member): void
    {
        $maxPhotos = config('profile.max_photos');

        if ($member->photos()->reorder()->count() >= $maxPhotos) {
            throw ValidationException::withMessages(['photo' => "You can have at most {$maxPhotos} photos."]);
        }
    }

    private function recordReview(Admin $admin, PhotoStatus $status, ?string $rejectionReason = null): void
    {
        $this->forceFill([
            'status' => $status,
            'rejection_reason' => $rejectionReason,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ])->save();
    }
}
