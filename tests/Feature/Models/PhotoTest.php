<?php

namespace Tests\Feature\Models;

use App\Enums\PhotoStatus;
use App\Models\Admin;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_approve_records_reviewer_and_time(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $admin = Admin::factory()->create();
        $photo = Photo::factory()->rejected()->create();

        $photo->approve($admin);
        $photo = $photo->fresh();

        $this->assertSame(PhotoStatus::Approved, $photo->status);
        $this->assertSame($admin->id, $photo->reviewed_by);
        $this->assertTrue($photo->reviewed_at->equalTo('2026-12-01 10:00:00'));
        $this->assertNull($photo->rejection_reason);
    }

    public function test_reject_stores_reason(): void
    {
        $admin = Admin::factory()->create();
        $photo = Photo::factory()->create();

        $photo->reject($admin, 'Face not visible');
        $photo = $photo->fresh();

        $this->assertSame(PhotoStatus::Rejected, $photo->status);
        $this->assertSame('Face not visible', $photo->rejection_reason);
        $this->assertSame($admin->id, $photo->reviewed_by);
        $this->assertNotNull($photo->reviewed_at);
    }

    public function test_pending_scope_returns_only_pending_photos(): void
    {
        $pending = Photo::factory()->create();
        Photo::factory()->approved()->create();

        $this->assertSame([$pending->id], Photo::pending()->pluck('id')->all());
    }

    public function test_url_passes_through_absolute_urls_and_resolves_stored_paths(): void
    {
        $remote = Photo::factory()->make(['path' => 'https://example.com/a.jpg']);
        $stored = Photo::factory()->make(['path' => 'photos/a.jpg']);

        $this->assertSame('https://example.com/a.jpg', $remote->url);
        $this->assertStringEndsWith('/storage/photos/a.jpg', $stored->url);
    }

    public function test_member_photos_are_ordered_by_position(): void
    {
        $user = User::factory()->create();
        foreach ([2, 0, 1] as $position) {
            Photo::factory()->for($user)->create(['position' => $position]);
        }

        $this->assertSame([0, 1, 2], $user->photos->pluck('position')->all());
    }

    public function test_primary_photo_is_lowest_position_approved_photo(): void
    {
        $user = User::factory()->create();
        Photo::factory()->for($user)->create(['position' => 0]);
        Photo::factory()->for($user)->approved()->create(['position' => 2]);
        Photo::factory()->for($user)->approved()->create(['position' => 1]);

        $this->assertSame(1, $user->primaryPhoto->position);
    }
}
