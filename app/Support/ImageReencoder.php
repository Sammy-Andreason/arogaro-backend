<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Re-encodes uploaded images with GD as metadata-free JPEGs, shared by profile photos and chat images.
 */
class ImageReencoder
{
    /**
     * Decode the upload, shrink it onto a white canvas, turn it upright and encode it as a JPEG. Re-encoding drops all
     * metadata, including any GPS location.
     *
     * The size is read from the header first, so an image of more than `$maxPixels` is refused before GD decodes it
     * (about 4 bytes a pixel) and exhausts the memory limit.
     *
     * @param  string  $field  the request field an unreadable or too large image is reported on
     * @param  int  $maxPixels  the most pixels (width × height) the source may have
     *
     * @throws ValidationException When the image cannot be read or has more than `$maxPixels` pixels.
     */
    public static function toJpeg(UploadedFile $file, int $maxSide, int $quality, string $field, int $maxPixels): string
    {
        $size = @getimagesize($file->getRealPath());

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages([$field => 'This image could not be read.']);
        }

        if ($maxPixels < $size[0] * $size[1]) {
            throw ValidationException::withMessages([$field => 'This image is too large.']);
        }

        $source = @imagecreatefromstring($file->get());

        if ($source === false) {
            throw ValidationException::withMessages([$field => 'This image could not be read.']);
        }

        $image = self::flattenedWithin($source, $maxSide);
        unset($source);

        if ($file->getMimeType() === 'image/jpeg') {
            $exif = @exif_read_data($file->getRealPath()) ?: [];
            $image = self::orientedUpright($image, $exif['Orientation'] ?? null);
        }

        return self::encodedJpeg($image, $quality);
    }

    /**
     * Copy the image onto a white canvas no longer than `$maxSide` on its longest side, in one resampling pass.
     * Transparency (alpha or a palette's transparent colour) becomes white.
     */
    private static function flattenedWithin(GdImage $source, int $maxSide): GdImage
    {
        imagepalettetotruecolor($source);

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxSide / max($width, $height));
        $targetWidth = (int) round($width * $scale);
        $targetHeight = (int) round($height * $scale);

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        if (! imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
            throw new RuntimeException('The image could not be resized.');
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
            $image = imagerotate($image, $angle, 0) ?: throw new RuntimeException('The image could not be rotated.');
        }

        if ($flip !== null && ! imageflip($image, $flip)) {
            throw new RuntimeException('The image could not be flipped.');
        }

        return $image;
    }

    private static function encodedJpeg(GdImage $image, int $quality): string
    {
        ob_start();

        try {
            $encoded = imagejpeg($image, null, $quality);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (! $encoded || $bytes === false || $bytes === '') {
            throw new RuntimeException('The image could not be encoded.');
        }

        return $bytes;
    }
}
