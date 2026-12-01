<?php

namespace App\Models;

use App\Enums\PhotoStatus;
use Database\Factories\PhotoFactory;
use GdImage;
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

        if (! Storage::disk('public')->put($path, self::normalisedJpeg($file))) {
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

    /**
     * Decode the upload, shrink it onto a white canvas, turn it upright and encode it as a JPEG. Re-encoding drops all
     * metadata, including any GPS location.
     *
     * @throws ValidationException When the image cannot be decoded.
     */
    private static function normalisedJpeg(UploadedFile $file): string
    {
        $source = @imagecreatefromstring($file->get());

        if ($source === false) {
            throw ValidationException::withMessages(['photo' => 'This image could not be read.']);
        }

        $image = self::flattenedAtStoredSize($source);
        unset($source);

        if ($file->getMimeType() === 'image/jpeg') {
            $exif = @exif_read_data($file->getRealPath()) ?: [];
            $image = self::orientedUpright($image, $exif['Orientation'] ?? null);
        }

        return self::encodedJpeg($image);
    }

    /**
     * Copy the image onto a white canvas no longer than the stored maximum on its longest side, in one resampling
     * pass. Transparency (alpha or a palette's transparent colour) becomes white.
     */
    private static function flattenedAtStoredSize(GdImage $source): GdImage
    {
        imagepalettetotruecolor($source);

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, config('profile.photo_stored_max_side') / max($width, $height));
        $targetWidth = (int) round($width * $scale);
        $targetHeight = (int) round($height * $scale);

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        if (! imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
            throw new RuntimeException('The photo could not be resized.');
        }

        return $canvas;
    }

    /**
     * Apply the Exif orientation (1–8), including the mirrored ones. GD rotates counter-clockwise, so "rotate 90°
     * clockwise to view" (6) is -90; 5 (transpose) and 7 (transverse) are a rotation followed by a horizontal flip.
     */
    private static function orientedUpright(GdImage $image, mixed $orientation): GdImage
    {
        [$angle, $flip] = match ($orientation) {
            2 => [0, IMG_FLIP_HORIZONTAL],
            3 => [180, null],
            4 => [0, IMG_FLIP_VERTICAL],
            5 => [-90, IMG_FLIP_HORIZONTAL],
            6 => [-90, null],
            7 => [90, IMG_FLIP_HORIZONTAL],
            8 => [90, null],
            default => [0, null],
        };

        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0) ?: throw new RuntimeException('The photo could not be rotated.');
        }

        if ($flip !== null && ! imageflip($image, $flip)) {
            throw new RuntimeException('The photo could not be flipped.');
        }

        return $image;
    }

    private static function encodedJpeg(GdImage $image): string
    {
        ob_start();

        try {
            $encoded = imagejpeg($image, null, config('profile.photo_jpeg_quality'));
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (! $encoded || $bytes === false || $bytes === '') {
            throw new RuntimeException('The photo could not be encoded.');
        }

        return $bytes;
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
