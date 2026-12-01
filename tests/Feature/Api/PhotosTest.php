<?php

namespace Tests\Feature\Api;

use App\Models\Photo;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhotosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function tokenFor(User $member): string
    {
        return $member->createToken('test')->plainTextToken;
    }

    private function upload(User $member, ?UploadedFile $file): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($member))
            ->postJson(route('me.photos.store'), $file === null ? [] : ['photo' => $file]);
    }

    private function remove(User $member, int $photoId): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($member))
            ->deleteJson(route('me.photos.destroy', $photoId));
    }

    private function storedBytes(Photo $photo): string
    {
        return Storage::disk('public')->get($photo->path);
    }

    /**
     * Build an 800×600 white JPEG with a red top-left corner and an Exif APP1 segment carrying the given orientation.
     */
    private function jpegWithOrientation(int $orientation): string
    {
        $image = imagecreatetruecolor(800, 600);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 0, 0, 99, 99, imagecolorallocate($image, 255, 0, 0));

        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();

        $tiff = 'II'.pack('v', 42).pack('V', 8)
            .pack('v', 1)
            .pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('v', $orientation).pack('v', 0)
            .pack('V', 0);
        $payload = "Exif\0\0".$tiff;
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    private function pngBytes(int $width, int $height, bool $transparent = false): string
    {
        $image = imagecreatetruecolor($width, $height);

        if ($transparent) {
            imagealphablending($image, false);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
            imagesavealpha($image, true);
        }

        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    public function test_requires_token(): void
    {
        $this->postJson(route('me.photos.store'))->assertUnauthorized();
        $this->deleteJson(route('me.photos.destroy', 1))->assertUnauthorized();
    }

    public function test_uploads_photo_as_pending(): void
    {
        $member = User::factory()->create();

        $response = $this->upload($member, UploadedFile::fake()->image('me.png', 800, 1000))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.position', 1);

        $this->assertStringEndsWith('.jpg', $response->json('data.url'));

        $files = Storage::disk('public')->allFiles("photos/{$member->id}");
        $this->assertCount(1, $files);
        $this->assertStringStartsWith("\xFF\xD8", Storage::disk('public')->get($files[0]));
    }

    public function test_positions_stay_compact(): void
    {
        $member = User::factory()->create();

        $ids = [];
        foreach ([1, 2, 3] as $expected) {
            $ids[] = $this->upload($member, UploadedFile::fake()->image("p{$expected}.jpg", 800, 800))
                ->assertCreated()
                ->assertJsonPath('data.position', $expected)
                ->json('data.id');
        }

        $this->remove($member, $ids[0])->assertNoContent();

        $this->assertSame(
            [$ids[1] => 1, $ids[2] => 2],
            $member->photos()->pluck('position', 'id')->all(),
        );

        $this->upload($member, UploadedFile::fake()->image('p4.jpg', 800, 800))
            ->assertCreated()
            ->assertJsonPath('data.position', 3);
    }

    public function test_large_photo_is_scaled_down(): void
    {
        $member = User::factory()->create();

        $id = $this->upload($member, UploadedFile::fake()->image('wide.jpg', 3000, 2000))
            ->assertCreated()
            ->json('data.id');

        [$width, $height] = getimagesizefromstring($this->storedBytes(Photo::find($id)));
        $this->assertSame(1600, $width);
        $this->assertEqualsWithDelta(1067, $height, 1);
    }

    /**
     * The source is 800×600 with a red top-left corner; each case gives the stored size and where that corner lands.
     *
     * @return array<string, array{int, array{int, int}, array{int, int}}>
     */
    public static function orientations(): array
    {
        return [
            '2 mirrored horizontally' => [2, [800, 600], [790, 10]],
            '3 upside down' => [3, [800, 600], [790, 590]],
            '4 mirrored vertically' => [4, [800, 600], [10, 590]],
            '5 transposed' => [5, [600, 800], [10, 10]],
            '6 rotated clockwise to view' => [6, [600, 800], [590, 10]],
            '7 transversed' => [7, [600, 800], [590, 790]],
            '8 rotated counter-clockwise to view' => [8, [600, 800], [10, 790]],
        ];
    }

    /**
     * @param  array{int, int}  $size
     * @param  array{int, int}  $redCorner
     */
    #[DataProvider('orientations')]
    public function test_upload_strips_metadata_and_applies_orientation(int $orientation, array $size, array $redCorner): void
    {
        $member = User::factory()->create();

        $id = $this->upload($member, UploadedFile::fake()->createWithContent('side.jpg', $this->jpegWithOrientation($orientation)))
            ->assertCreated()
            ->json('data.id');

        $bytes = $this->storedBytes(Photo::find($id));
        [$width, $height] = getimagesizefromstring($bytes);
        $this->assertSame($size, [$width, $height]);

        $stored = imagecreatefromstring($bytes);
        $red = imagecolorat($stored, ...$redCorner);
        $this->assertGreaterThan(200, ($red >> 16) & 0xFF);
        $this->assertLessThan(80, ($red >> 8) & 0xFF);

        $oppositeCorner = [$width - 1 - $redCorner[0], $height - 1 - $redCorner[1]];
        $this->assertGreaterThan(200, (imagecolorat($stored, ...$oppositeCorner) >> 8) & 0xFF);

        $this->assertStringNotContainsString("Exif\0\0", $bytes);
    }

    public function test_png_transparency_becomes_white(): void
    {
        $member = User::factory()->create();

        $id = $this->upload($member, UploadedFile::fake()->createWithContent('clear.png', $this->pngBytes(500, 500, transparent: true)))
            ->assertCreated()
            ->json('data.id');

        $pixel = imagecolorat(imagecreatefromstring($this->storedBytes(Photo::find($id))), 250, 250);
        $this->assertGreaterThan(245, ($pixel >> 16) & 0xFF);
        $this->assertGreaterThan(245, ($pixel >> 8) & 0xFF);
        $this->assertGreaterThan(245, $pixel & 0xFF);
    }

    public function test_palette_png_transparency_becomes_white(): void
    {
        $member = User::factory()->create();

        $image = imagecreate(500, 500);
        imagecolortransparent($image, imagecolorallocate($image, 0, 255, 0));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        $id = $this->upload($member, UploadedFile::fake()->createWithContent('palette.png', $png))
            ->assertCreated()
            ->json('data.id');

        $pixel = imagecolorat(imagecreatefromstring($this->storedBytes(Photo::find($id))), 250, 250);
        $this->assertGreaterThan(245, ($pixel >> 16) & 0xFF);
        $this->assertGreaterThan(245, ($pixel >> 8) & 0xFF);
        $this->assertGreaterThan(245, $pixel & 0xFF);
    }

    /**
     * @return array<string, array{Closure(): ?UploadedFile}>
     */
    public static function invalidUploads(): array
    {
        return [
            'no file' => [fn (): ?UploadedFile => null],
            'a pdf' => [fn (): UploadedFile => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
            'too small' => [fn (): UploadedFile => UploadedFile::fake()->image('small.jpg', 300, 300)],
            'too wide' => [fn (): UploadedFile => UploadedFile::fake()->image('wide.jpg', 5000, 1000)],
            'too heavy' => [fn (): UploadedFile => UploadedFile::fake()->image('big.jpg', 800, 800)->size(9000)],
            'not an image' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('x.jpg', 'not an image')],
        ];
    }

    /**
     * @param  Closure(): ?UploadedFile  $makeFile
     */
    #[DataProvider('invalidUploads')]
    public function test_rejects_invalid_uploads(Closure $makeFile): void
    {
        $member = User::factory()->create();

        $this->upload($member, $makeFile())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertSame(0, $member->photos()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_truncated_image_is_refused_not_crashed(): void
    {
        $member = User::factory()->create();
        $cut = substr($this->pngBytes(800, 800), 0, 60);

        $this->upload($member, UploadedFile::fake()->createWithContent('cut.png', $cut))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo' => 'This image could not be read.']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_seventh_photo_is_refused_and_leaves_no_file(): void
    {
        $member = User::factory()->create();
        Photo::factory()->for($member)->count(6)->create();

        $this->upload($member, UploadedFile::fake()->image('seventh.jpg', 800, 800))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo' => 'You can have at most 6 photos.']);

        $this->assertSame(6, $member->photos()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_first_photo_can_complete_onboarding(): void
    {
        $member = User::factory()->readyToOnboard()->create();

        $this->assertNull($member->onboarded_at);

        $this->upload($member, UploadedFile::fake()->image('me.jpg', 800, 800))
            ->assertCreated()
            ->assertJsonPath('meta.onboarded', true);

        $this->assertNotNull($member->fresh()->onboarded_at);
    }

    public function test_upload_for_unfinished_member_reports_not_onboarded(): void
    {
        $member = User::factory()->unfinished()->create();

        $this->upload($member, UploadedFile::fake()->image('me.jpg', 800, 800))
            ->assertCreated()
            ->assertJsonPath('meta.onboarded', false);
    }

    public function test_oversized_photo_id_is_not_found(): void
    {
        $member = User::factory()->create();

        $this->withToken($this->tokenFor($member))
            ->deleteJson('/api/v1/me/photos/99999999999999999999')
            ->assertNotFound();
    }

    public function test_eleventh_upload_in_a_minute_is_throttled(): void
    {
        $member = User::factory()->create();

        foreach (range(1, 10) as $attempt) {
            $this->upload($member, UploadedFile::fake()->image("p{$attempt}.jpg", 400, 400))->assertStatus($attempt <= 6 ? 201 : 422);
        }

        $this->upload($member, UploadedFile::fake()->image('p11.jpg', 400, 400))->assertTooManyRequests();
    }

    public function test_deletes_own_photo_and_its_file(): void
    {
        $member = User::factory()->unfinished()->create();

        $id = $this->upload($member, UploadedFile::fake()->image('me.jpg', 800, 800))->json('data.id');
        $path = Photo::find($id)->path;
        Storage::disk('public')->assertExists($path);

        $this->remove($member, $id)->assertNoContent();

        $this->assertDatabaseMissing('photos', ['id' => $id]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_cannot_delete_another_members_photo(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $id = $this->upload($owner, UploadedFile::fake()->image('me.jpg', 800, 800))->json('data.id');
        $path = Photo::find($id)->path;

        $this->remove($member, $id)->assertNotFound();

        $this->assertDatabaseHas('photos', ['id' => $id]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_cannot_delete_last_photo_once_onboarded(): void
    {
        $onboarded = User::factory()->create();
        $onlyPhoto = Photo::factory()->for($onboarded)->create();

        $this->remove($onboarded, $onlyPhoto->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo' => 'Add another photo before removing your last one.']);
        $this->assertModelExists($onlyPhoto);

        $unfinished = User::factory()->unfinished()->create();
        $theirPhoto = Photo::factory()->for($unfinished)->create();

        $this->remove($unfinished, $theirPhoto->id)->assertNoContent();
        $this->assertModelMissing($theirPhoto);
    }

    public function test_deleting_a_photo_with_a_url_path_keeps_storage_untouched(): void
    {
        $member = User::factory()->unfinished()->create();
        $photo = Photo::factory()->for($member)->create();
        $this->assertStringStartsWith('https://', $photo->path);
        Storage::disk('public')->put('unrelated.txt', 'keep me');

        $this->remove($member, $photo->id)->assertNoContent();

        $this->assertModelMissing($photo);
        $this->assertSame(['unrelated.txt'], Storage::disk('public')->allFiles());
    }

    public function test_removing_a_stale_copy_of_a_removed_photo_changes_nothing(): void
    {
        $member = User::factory()->create();
        $ids = [];
        foreach ([1, 2, 3] as $position) {
            $ids[] = $this->upload($member, UploadedFile::fake()->image("p{$position}.jpg", 800, 800))->json('data.id');
        }

        $first = Photo::find($ids[0]);
        $staleCopy = Photo::find($ids[0]);

        $first->removeFromProfile();

        try {
            $staleCopy->removeFromProfile();
            $this->fail('Removing an already removed photo should throw.');
        } catch (ModelNotFoundException) {
            $this->assertSame([$ids[1] => 1, $ids[2] => 2], $member->photos()->pluck('position', 'id')->all());
        }
    }
}
