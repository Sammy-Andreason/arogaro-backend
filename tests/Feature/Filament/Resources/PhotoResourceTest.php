<?php

namespace Tests\Feature\Filament\Resources;

use App\Enums\PhotoStatus;
use App\Filament\Resources\Photos\Pages\ListPhotos;
use App\Filament\Resources\Photos\PhotoResource;
use App\Models\Admin;
use App\Models\Photo;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PhotoResourceTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::factory()->create();
        $this->actingAs($this->admin, 'admin');
    }

    public function test_queue_shows_pending_photos_by_default(): void
    {
        $user = User::factory()->create();
        $pending = Photo::factory()->for($user)->create();
        $approved = Photo::factory()->approved()->for($user)->create();

        Livewire::test(ListPhotos::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$approved]);
    }

    public function test_approve_action_marks_photo_approved_by_current_admin(): void
    {
        $photo = Photo::factory()->for(User::factory())->create();

        Livewire::test(ListPhotos::class)
            ->callAction(TestAction::make('approve')->table($photo))
            ->assertNotified('Photo approved');

        $photo->refresh();
        $this->assertSame(PhotoStatus::Approved, $photo->status);
        $this->assertSame($this->admin->id, $photo->reviewed_by);
    }

    public function test_reject_action_requires_reason(): void
    {
        $photo = Photo::factory()->for(User::factory())->create();

        Livewire::test(ListPhotos::class)
            ->callAction(TestAction::make('reject')->table($photo), data: ['rejection_reason' => ''])
            ->assertHasFormErrors(['rejection_reason' => 'required']);

        $this->assertSame(PhotoStatus::Pending, $photo->refresh()->status);
    }

    public function test_reject_action_stores_reason(): void
    {
        $photo = Photo::factory()->for(User::factory())->create();

        Livewire::test(ListPhotos::class)
            ->callAction(TestAction::make('reject')->table($photo), data: ['rejection_reason' => 'Face not visible'])
            ->assertHasNoFormErrors();

        $photo->refresh();
        $this->assertSame(PhotoStatus::Rejected, $photo->status);
        $this->assertSame('Face not visible', $photo->rejection_reason);
        $this->assertSame($this->admin->id, $photo->reviewed_by);
    }

    public function test_bulk_approve_approves_all_selected(): void
    {
        $user = User::factory()->create();
        $photos = Photo::factory()->count(3)->for($user)->create();

        Livewire::test(ListPhotos::class)
            ->selectTableRecords($photos)
            ->callAction(TestAction::make('approveSelected')->table()->bulk());

        $this->assertSame(3, Photo::where('status', PhotoStatus::Approved)->where('reviewed_by', $this->admin->id)->count());
    }

    public function test_bulk_approve_keeps_review_of_already_approved_photos(): void
    {
        $user = User::factory()->create();
        $earlier = Admin::factory()->create();
        $alreadyApproved = Photo::factory()->approved()->for($user)->create(['reviewed_by' => $earlier->id]);
        $pending = Photo::factory()->for($user)->create();

        Livewire::test(ListPhotos::class)
            ->filterTable('status', null)
            ->selectTableRecords([$alreadyApproved, $pending])
            ->callAction(TestAction::make('approveSelected')->table()->bulk());

        $this->assertSame($earlier->id, $alreadyApproved->refresh()->reviewed_by);
        $this->assertSame($this->admin->id, $pending->refresh()->reviewed_by);
    }

    public function test_queue_shows_phone_for_member_who_has_not_finished_sign_up(): void
    {
        $unfinished = User::factory()->unfinished()->create(['phone' => '+97517444444']);
        $photo = Photo::factory()->for($unfinished)->create();

        Livewire::test(ListPhotos::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$photo])
            ->assertTableColumnStateSet('user.name', '+97517444444', $photo)
            ->assertSee('+97517444444');
    }

    public function test_queue_page_is_titled_photo_review(): void
    {
        $page = Livewire::test(ListPhotos::class)->assertOk();

        $this->assertSame('Photo review', $page->instance()->getTitle());
        $this->assertSame('Photo review', PhotoResource::getBreadcrumb());
    }
}
