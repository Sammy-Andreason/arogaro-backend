<?php

namespace Tests\Unit\Support;

use App\Support\ImageReencoder;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Uses the application test case: the "cannot read" error is a ValidationException, which needs the validator.
 */
class ImageReencoderTest extends TestCase
{
    public function test_shrinks_the_longest_side_and_encodes_a_jpeg(): void
    {
        $bytes = ImageReencoder::toJpeg(UploadedFile::fake()->image('tall.png', 600, 1200), 300, 80, 'image', 1200 * 1200);

        [$width, $height, $type] = getimagesizefromstring($bytes);
        $this->assertSame([150, 300, IMAGETYPE_JPEG], [$width, $height, $type]);
    }

    public function test_keeps_a_small_image_at_its_size(): void
    {
        $bytes = ImageReencoder::toJpeg(UploadedFile::fake()->image('small.jpg', 200, 100), 300, 80, 'image', 200 * 100);

        $this->assertSame([200, 100], array_slice(getimagesizefromstring($bytes), 0, 2));
    }

    public function test_an_unreadable_image_is_a_validation_error_on_the_given_field(): void
    {
        $file = UploadedFile::fake()->createWithContent('x.jpg', 'not an image');

        $this->assertThrows(
            fn () => ImageReencoder::toJpeg($file, 300, 80, 'photo', 1000),
            fn (ValidationException $exception): bool => $exception->errors() === ['photo' => ['This image could not be read.']],
        );
    }

    public function test_an_image_over_the_pixel_cap_is_refused_before_decoding(): void
    {
        $file = UploadedFile::fake()->image('wide.png', 101, 100);

        $this->assertThrows(
            fn () => ImageReencoder::toJpeg($file, 300, 80, 'image', 100 * 100),
            fn (ValidationException $exception): bool => $exception->errors() === ['image' => ['This image is too large.']],
        );
    }
}
