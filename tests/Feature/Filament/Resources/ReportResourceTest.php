<?php

namespace Tests\Feature\Filament\Resources;

use App\Enums\AccountStatus;
use App\Enums\ReportStatus;
use App\Filament\Resources\Reports\Pages\ListReports;
use App\Filament\Resources\Reports\Pages\ViewReport;
use App\Models\Admin;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportResourceTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::factory()->create();
        $this->actingAs($this->admin, 'admin');
    }

    public function test_list_shows_open_reports_by_default(): void
    {
        $open = Report::factory()->create();
        $dismissed = Report::factory()->dismissed()->create();

        Livewire::test(ListReports::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$open])
            ->assertCanNotSeeTableRecords([$dismissed]);
    }

    public function test_list_counts_reports_against_the_reported_member(): void
    {
        $member = User::factory()->create();
        $report = Report::factory()->create(['reported_id' => $member->id]);
        Report::factory()->dismissed()->create(['reported_id' => $member->id]);
        Report::factory()->create();

        Livewire::test(ListReports::class)
            ->assertTableColumnStateSet('reported.reports_against_count', 2, $report);
    }

    public function test_list_and_view_render_reports_whose_members_were_deleted(): void
    {
        $report = Report::factory()->create();
        $report->reporter->delete();
        $report->reported->delete();
        $report->refresh();

        Livewire::test(ListReports::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$report])
            ->assertSee('Deleted member');

        Livewire::test(ViewReport::class, ['record' => $report->getRouteKey()])
            ->assertOk()
            ->assertSee('Deleted member')
            ->assertActionVisible('dismiss')
            ->assertActionHidden('suspendMember')
            ->assertActionHidden('banMember');
    }

    public function test_dismiss_closes_report_without_touching_member(): void
    {
        $report = Report::factory()->create();

        Livewire::test(ViewReport::class, ['record' => $report->getRouteKey()])
            ->callAction('dismiss', data: ['resolution_note' => 'Nothing against the rules'])
            ->assertNotified('Report dismissed');

        $report->refresh();
        $this->assertSame(ReportStatus::Dismissed, $report->status);
        $this->assertSame($this->admin->id, $report->resolved_by);
        $this->assertSame('Nothing against the rules', $report->resolution_note);
        $this->assertSame(AccountStatus::Active, $report->reported->status);
    }

    public function test_suspending_from_report_revokes_tokens(): void
    {
        $report = Report::factory()->create();
        $report->reported->createToken('app');

        Livewire::test(ViewReport::class, ['record' => $report->getRouteKey()])
            ->callAction('suspendMember');

        $this->assertSame(0, $report->reported->tokens()->count());
    }

    public function test_suspend_member_suspends_reported_member_and_actions_report(): void
    {
        $report = Report::factory()->create();

        Livewire::test(ViewReport::class, ['record' => $report->getRouteKey()])
            ->callAction('suspendMember')
            ->assertNotified('Member suspended');

        $report->refresh();
        $this->assertSame(ReportStatus::Actioned, $report->status);
        $this->assertSame($this->admin->id, $report->resolved_by);
        $this->assertNull($report->resolution_note);
        $this->assertSame(AccountStatus::Suspended, $report->reported->status);
    }

    public function test_ban_member_bans_reported_member_and_actions_report(): void
    {
        $report = Report::factory()->create();

        Livewire::test(ViewReport::class, ['record' => $report->getRouteKey()])
            ->callAction('banMember', data: ['resolution_note' => 'Scam messages'])
            ->assertNotified('Member banned');

        $report->refresh();
        $this->assertSame(ReportStatus::Actioned, $report->status);
        $this->assertSame($this->admin->id, $report->resolved_by);
        $this->assertSame('Scam messages', $report->resolution_note);
        $this->assertSame(AccountStatus::Banned, $report->reported->status);
        $this->assertSame(AccountStatus::Active, $report->reporter->status);
    }

    public function test_actions_are_hidden_on_resolved_report(): void
    {
        $report = Report::factory()->dismissed()->create();

        Livewire::test(ViewReport::class, ['record' => $report->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('dismiss')
            ->assertActionHidden('suspendMember')
            ->assertActionHidden('banMember');
    }

    public function test_ban_on_report_resolved_elsewhere_changes_nothing(): void
    {
        $report = Report::factory()->create();
        $otherAdmin = Admin::factory()->create();

        $page = Livewire::test(ViewReport::class, ['record' => $report->getRouteKey()]);

        Report::findOrFail($report->id)->resolve($otherAdmin, ReportStatus::Dismissed, 'Handled in another tab');

        $page->callAction('banMember')
            ->assertNotified('This report was already resolved')
            ->assertNotNotified('Member banned')
            ->assertActionHidden('banMember');

        $report->refresh();
        $this->assertSame(ReportStatus::Dismissed, $report->status);
        $this->assertSame($otherAdmin->id, $report->resolved_by);
        $this->assertSame('Handled in another tab', $report->resolution_note);
        $this->assertSame(AccountStatus::Active, $report->reported->status);
    }

    public function test_list_shows_phone_for_member_who_has_not_finished_sign_up(): void
    {
        $unfinished = User::factory()->unfinished()->create(['phone' => '+97517555555']);
        $report = Report::factory()->create(['reported_id' => $unfinished->id]);

        Livewire::test(ListReports::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$report])
            ->assertSee('+97517555555');
    }
}
