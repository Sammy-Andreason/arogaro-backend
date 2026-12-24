<?php

namespace Tests;

use App\Models\Interest;
use App\Models\Photo;
use App\Models\User;
use App\Models\UserMatch;
use GdImage;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * A fresh API token for the member, for `withToken()`.
     */
    protected function tokenFor(User $member): string
    {
        return $member->createToken('test')->plainTextToken;
    }

    /**
     * Match the viewer with a new member who has one approved photo and one interest.
     */
    protected function matchWithNewMember(User $viewer, ?User $member = null): UserMatch
    {
        $member ??= User::factory()->create();
        Photo::factory()->approved()->for($member)->create();
        $member->interests()->attach(Interest::factory()->create());

        return UserMatch::factory()->create(['user_one_id' => $viewer->id, 'user_two_id' => $member->id]);
    }

    /**
     * How many database queries run during the callback.
     */
    protected function queriesDuring(callable $callback): int
    {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $callback();

        return $queries;
    }

    /**
     * The path of a file in `tests/Fixtures`.
     */
    protected function fixture(string $name): string
    {
        return base_path("tests/Fixtures/{$name}");
    }

    /**
     * Encode the image (a black 16×16 one by default) as a JPEG with an Exif APP1 segment whose first IFD holds the
     * one 12-byte entry, followed by `$afterIfd` (data the entry points at, from offset 26).
     */
    protected function jpegWithExif(string $ifdEntry, string $afterIfd = '', ?GdImage $image = null): string
    {
        ob_start();
        imagejpeg($image ?? imagecreatetruecolor(16, 16), null, 95);
        $jpeg = ob_get_clean();

        $tiff = 'II'.pack('v', 42).pack('V', 8).pack('v', 1).$ifdEntry.pack('V', 0).$afterIfd;
        $payload = "Exif\0\0".$tiff;
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }
}
