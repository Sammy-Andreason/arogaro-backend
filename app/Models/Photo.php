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
     * Remove the stored file when a photo row is deleted. A database cascade (deleting the member) skips this.
     */
    protected static function booted(): void
    {
        static::deleted(function (self $photo): void {
            if (! $photo->isRemote()) {
                Storage::disk('public')->delete($photo->path);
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
        static::ensureRoomForAnotherPhoto($member);

        $path = "photos/{$member->id}/".Str::uuid().'.jpg';
        Storage::disk('public')->put($path, static::normalisedJpeg($file));

        try {
            return DB::transaction(function () use ($member, $path): self {
                $lockedMember = User::whereKey($member->id)->lockForUpdate()->first();

                static::ensureRoomForAnotherPhoto($lockedMember);

                $photo = (new static)->forceFill([
                    'user_id' => $lockedMember->id,
                    'path' => $path,
                    'position' => (int) $lockedMember->photos()->reorder()->max('position') + 1,
                    'status' => PhotoStatus::Pending,
                ]);
                $photo->save();
                $photo->refresh();

                $lockedMember->completeOnboardingIfReady();

                return $photo;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }
    }

    /**
     * Delete this photo and close the gap so the member's positions stay 1..n. An onboarded member must keep one photo.
     *
     * @throws ValidationException When this is an onboarded member's only photo.
     */
    public function removeFromProfile(User $member): void
    {
        DB::transaction(function () use ($member): void {
            $lockedMember = User::whereKey($member->id)->lockForUpdate()->first();

            if ($lockedMember->isOnboarded() && $lockedMember->photos()->whereKeyNot($this->id)->doesntExist()) {
                throw ValidationException::withMessages(['photo' => 'Add another photo before removing your last one.']);
            }

            $this->delete();

            $lockedMember->photos()->where('position', '>', $this->position)->decrement('position');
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
     * Decode the upload, shrink it to the stored size, turn it upright, flatten transparency onto white and encode it
     * as a JPEG. Re-encoding drops all metadata, including any GPS location.
     *
     * @throws ValidationException When the image cannot be decoded.
     */
    private static function normalisedJpeg(UploadedFile $file): string
    {
        $image = @imagecreatefromstring($file->get());

        if ($image === false) {
            throw ValidationException::withMessages(['photo' => 'This image could not be read.']);
        }

        imagepalettetotruecolor($image);
        $image = static::scaledToStoredSize($image);

        if ($file->getMimeType() === 'image/jpeg') {
            $image = static::rotatedUpright($image, @exif_read_data($file->getRealPath()) ?: []);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagejpeg($canvas, null, config('profile.photo_jpeg_quality'));

        return ob_get_clean();
    }

    /**
     * Scale down proportionally so the longest side is at most the stored maximum. Smaller images are left alone.
     */
    private static function scaledToStoredSize(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longestSide = max($width, $height);
        $maxSide = config('profile.photo_stored_max_side');

        if ($longestSide <= $maxSide) {
            return $image;
        }

        $scale = $maxSide / $longestSide;

        return imagescale($image, (int) round($width * $scale), (int) round($height * $scale))
            ?: throw new RuntimeException('The photo could not be resized.');
    }

    /**
     * Apply the Exif orientation. GD rotates counter-clockwise, so "rotate 90° clockwise to view" (6) is -90.
     *
     * @param  array<string, mixed>  $exif
     */
    private static function rotatedUpright(GdImage $image, array $exif): GdImage
    {
        $angle = match ($exif['Orientation'] ?? null) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => null,
        };

        if ($angle === null) {
            return $image;
        }

        return imagerotate($image, $angle, 0) ?: throw new RuntimeException('The photo could not be rotated.');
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
