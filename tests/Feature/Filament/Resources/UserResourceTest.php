<?php

namespace Tests\Feature\Filament\Resources;

use App\Enums\AccountStatus;
use App\Enums\PhotoStatus;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\RelationManagers\PhotosRelationManager;
use App\Filament\Resources\Users\RelationManagers\ReportsAgainstRelationManager;
use App\Filament\Resources\Users\UserResource;
use App\Models\Admin;
use App\Models\Photo;
use App\Models\Report;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_list_shows_members_and_searches_by_phone(): void
    {
        $tashi = User::factory()->create(['phone' => '+97517111111']);
        $pema = User::factory()->create(['phone' => '+97517222222']);
        Photo::factory()->approved()->for($tashi)->create();

        Livewire::test(ListUsers::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$tashi, $pema])
            ->searchTable('17111111')
            ->assertCanSeeTableRecords([$tashi])
            ->assertCanNotSeeTableRecords([$pema]);
    }

    public function test_list_searches_by_name_parts(): void
    {
        $tashi = User::factory()->create(['first_name' => 'Tashi', 'last_name' => 'Wangmo']);
        $pema = User::factory()->create(['first_name' => 'Pema', 'last_name' => 'Dorji']);

        Livewire::test(ListUsers::class)
            ->searchTable('Wangmo')
            ->assertCanSeeTableRecords([$tashi])
            ->assertCanNotSeeTableRecords([$pema]);
    }

    public function test_list_renders_member_who_has_not_finished_sign_up(): void
    {
        $unfinished = User::factory()->unfinished()->create(['phone' => '+97517333333']);

        Livewire::test(ListUsers::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$unfinished])
            ->assertTableColumnStateSet('verified_at', false, $unfinished)
            ->assertTableColumnStateSet('onboarded_at', false, $unfinished)
            ->assertSee('+97517333333');

        Livewire::test(ViewUser::class, ['record' => $unfinished->getRouteKey()])
            ->assertOk()
            ->assertSee('+97517333333');

        $this->get(UserResource::getUrl('view', ['record' => $unfinished]))->assertOk();
    }

    public function test_view_page_renders_onboarded_member_with_activity(): void
    {
        $member = User::factory()->verified()->create();
        $photo = Photo::factory()->approved()->for($member)->create();
        $report = Report::factory()->create(['reported_id' => $member->id]);

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->assertOk()
            ->assertSee([$member->name, $member->zodiacSign->getLabel(), 'Profile', 'Preferences', 'Activity']);

        Livewire::test(PhotosRelationManager::class, ['ownerRecord' => $member, 'pageClass' => ViewUser::class])
            ->assertOk()
            ->assertCanSeeTableRecords([$photo]);

        Livewire::test(ReportsAgainstRelationManager::class, ['ownerRecord' => $member, 'pageClass' => ViewUser::class])
            ->assertOk()
            ->assertCanSeeTableRecords([$report]);
    }

    public function test_status_filter_shows_only_banned_members(): void
    {
        $active = User::factory()->create();
        $banned = User::factory()->banned()->create();

        Livewire::test(ListUsers::class)
            ->filterTable('status', AccountStatus::Banned->value)
            ->assertCanSeeTableRecords([$banned])
            ->assertCanNotSeeTableRecords([$active]);
    }

    public function test_banning_from_member_page_revokes_tokens(): void
    {
        $member = User::factory()->create();
        $member->createToken('app');

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->callAction('ban');

        $this->assertSame(0, $member->tokens()->count());
    }

    public function test_ban_action_bans_member(): void
    {
        $member = User::factory()->create();
        $this->assertTrue(User::discoverable()->whereKey($member->id)->exists());

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->callAction('ban')
            ->assertNotified();

        $this->assertSame(AccountStatus::Banned, $member->fresh()->status);
        $this->assertFalse(User::discoverable()->whereKey($member->id)->exists());
    }

    public function test_suspend_action_suspends_member(): void
    {
        $member = User::factory()->create();

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->callAction('suspend')
            ->assertNotified();

        $this->assertSame(AccountStatus::Suspended, $member->fresh()->status);
    }

    public function test_reactivate_action_restores_banned_member(): void
    {
        $member = User::factory()->banned()->create();

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->assertActionVisible('reactivate')
            ->callAction('reactivate')
            ->assertNotified();

        $this->assertSame(AccountStatus::Active, $member->fresh()->status);
        $this->assertTrue(User::discoverable()->whereKey($member->id)->exists());
    }

    public function test_reactivate_action_is_hidden_for_active_member(): void
    {
        $member = User::factory()->create();

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->assertActionHidden('reactivate');
    }

    public function test_verify_action_sets_verified_at(): void
    {
        $member = User::factory()->create();

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->assertActionHidden('revokeVerification')
            ->callAction('verify')
            ->assertNotified();

        $this->assertTrue($member->fresh()->isVerified());
    }

    public function test_revoke_verification_action_clears_verified_at(): void
    {
        $member = User::factory()->verified()->create();

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->assertActionHidden('verify')
            ->callAction('revokeVerification')
            ->assertNotified();

        $this->assertFalse($member->fresh()->isVerified());
    }

    public function test_ban_action_is_hidden_for_already_banned_member(): void
    {
        $member = User::factory()->banned()->create();

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->assertActionHidden('ban')
            ->assertActionHidden('suspend')
            ->assertActionVisible('reactivate');
    }

    public function test_suspended_member_can_be_banned_or_reactivated(): void
    {
        $member = User::factory()->suspended()->create();

        Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()])
            ->assertActionHidden('suspend')
            ->assertActionVisible('ban')
            ->assertActionVisible('reactivate');
    }

    public function test_member_session_cannot_reach_members_list(): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->create(), 'web');

        $this->get(UserResource::getUrl('index'))->assertRedirect('/admin/login');
    }

    public function test_resource_has_no_create_or_edit_pages(): void
    {
        $this->assertSame(['index', 'view'], array_keys(UserResource::getPages()));
    }

    public function test_photos_tab_shows_every_status_without_member_column(): void
    {
        $member = User::factory()->create();
        $photos = [
            Photo::factory()->for($member)->create(['position' => 1]),
            Photo::factory()->approved()->for($member)->create(['position' => 2]),
            Photo::factory()->rejected()->for($member)->create(['position' => 3]),
        ];

        Livewire::test(PhotosRelationManager::class, ['ownerRecord' => $member, 'pageClass' => ViewUser::class])
            ->assertCanSeeTableRecords($photos)
            ->assertTableColumnHidden('user.name');
    }

    public function test_stale_status_action_warns_and_changes_nothing(): void
    {
        $member = User::factory()->create();

        $page = Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()]);

        User::findOrFail($member->id)->changeStatus(AccountStatus::Suspended);

        $page->callAction('suspend')
            ->assertNotified('Member is already suspended')
            ->assertNotNotified('Member suspended')
            ->assertActionHidden('suspend');

        $this->assertSame(AccountStatus::Suspended, $member->fresh()->status);
    }

    public function test_stale_suspend_on_member_banned_elsewhere_keeps_the_ban(): void
    {
        $member = User::factory()->create();

        $page = Livewire::test(ViewUser::class, ['record' => $member->getRouteKey()]);

        User::findOrFail($member->id)->changeStatus(AccountStatus::Banned);

        $page->callAction('suspend')
            ->assertNotified('Member is already banned')
            ->assertNotNotified('Member suspended');

        $this->assertSame(AccountStatus::Banned, $member->fresh()->status);
    }

    public function test_staff_can_approve_and_reject_from_members_photos_tab(): void
    {
        $member = User::factory()->create();
        $toApprove = Photo::factory()->for($member)->create(['position' => 1]);
        $toReject = Photo::factory()->for($member)->create(['position' => 2]);

        Livewire::test(PhotosRelationManager::class, ['ownerRecord' => $member, 'pageClass' => ViewUser::class])
            ->callAction(TestAction::make('approve')->table($toApprove))
            ->assertNotified('Photo approved')
            ->callAction(TestAction::make('reject')->table($toReject), data: ['rejection_reason' => 'Face not visible'])
            ->assertHasNoFormErrors()
            ->assertNotified('Photo rejected');

        $adminId = auth('admin')->id();
        $toApprove->refresh();
        $toReject->refresh();
        $this->assertSame(PhotoStatus::Approved, $toApprove->status);
        $this->assertSame($adminId, $toApprove->reviewed_by);
        $this->assertSame(PhotoStatus::Rejected, $toReject->status);
        $this->assertSame('Face not visible', $toReject->rejection_reason);
        $this->assertSame($adminId, $toReject->reviewed_by);
    }
}
