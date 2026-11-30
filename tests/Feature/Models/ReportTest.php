<?php

namespace Tests\Feature\Models;

use App\Enums\AccountStatus;
use App\Enums\ReportStatus;
use App\Models\Admin;
use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolve_closes_open_report(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $admin = Admin::factory()->create();
        $report = Report::factory()->create();

        $report->resolve($admin, ReportStatus::Actioned, 'Warned member');

        $this->assertSame(ReportStatus::Actioned, $report->status);
        $this->assertFalse($report->isOpen());
        $fresh = $report->fresh();
        $this->assertSame($admin->id, $fresh->resolved_by);
        $this->assertSame('Warned member', $fresh->resolution_note);
        $this->assertTrue($fresh->resolved_at->equalTo('2026-12-01 10:00:00'));
    }

    public function test_resolve_refuses_reopening_outcome(): void
    {
        $this->expectException(LogicException::class);

        Report::factory()->create()->resolve(Admin::factory()->create(), ReportStatus::Open);
    }

    public function test_resolve_refuses_already_resolved_report(): void
    {
        $original = Admin::factory()->create();
        $report = Report::factory()->dismissed()->create(['resolved_by' => $original->id]);

        try {
            $report->resolve(Admin::factory()->create(), ReportStatus::Actioned);
            $this->fail('Expected LogicException.');
        } catch (LogicException) {
            $this->assertSame($original->id, $report->fresh()->resolved_by);
            $this->assertSame(ReportStatus::Dismissed, $report->fresh()->status);
        }
    }

    public function test_resolve_refuses_stale_copy_resolved_elsewhere(): void
    {
        [$one, $two] = [Admin::factory()->create(), Admin::factory()->create()];
        $report = Report::factory()->create();
        $copyA = Report::find($report->id);
        $copyB = Report::find($report->id);

        $copyA->resolve($one, ReportStatus::Actioned);

        try {
            $copyB->resolve($two, ReportStatus::Dismissed);
            $this->fail('Expected LogicException.');
        } catch (LogicException) {
            $fresh = $report->fresh();
            $this->assertSame($one->id, $fresh->resolved_by);
            $this->assertSame(ReportStatus::Actioned, $fresh->status);
        }
    }

    public function test_open_scope_returns_only_open_reports(): void
    {
        $open = Report::factory()->create();
        Report::factory()->dismissed()->create();

        $this->assertSame([$open->id], Report::open()->pluck('id')->all());
    }

    public function test_report_survives_deleting_reported_member(): void
    {
        $report = Report::factory()->create();

        $report->reported->delete();

        $report = $report->fresh();
        $this->assertNotNull($report);
        $this->assertNull($report->reported_id);
        $this->assertNull($report->reported);
        $this->assertNotNull($report->reporter);
    }

    public function test_resolve_with_member_status_actions_report_and_changes_member(): void
    {
        $admin = Admin::factory()->create();
        $report = Report::factory()->create();

        $report->resolveWithMemberStatus($admin, ReportStatus::Actioned, AccountStatus::Banned, 'Scam messages');

        $fresh = $report->fresh();
        $this->assertSame(ReportStatus::Actioned, $fresh->status);
        $this->assertSame('Scam messages', $fresh->resolution_note);
        $this->assertSame(AccountStatus::Banned, $fresh->reported->status);
        $this->assertSame(AccountStatus::Active, $fresh->reporter->status);
    }

    public function test_resolve_with_member_status_leaves_member_untouched_when_resolved_elsewhere(): void
    {
        $report = Report::factory()->create();
        Report::findOrFail($report->id)->resolve(Admin::factory()->create(), ReportStatus::Dismissed);

        try {
            $report->resolveWithMemberStatus(Admin::factory()->create(), ReportStatus::Actioned, AccountStatus::Banned);
            $this->fail('Expected a LogicException for a report resolved elsewhere.');
        } catch (LogicException $exception) {
            $this->assertSame('Report already resolved.', $exception->getMessage());
        }

        $fresh = $report->fresh();
        $this->assertSame(ReportStatus::Dismissed, $fresh->status);
        $this->assertSame(AccountStatus::Active, $fresh->reported->status);
    }

    public function test_suspend_outcome_does_not_downgrade_banned_member(): void
    {
        $report = Report::factory()->create();
        $report->reported->changeStatus(AccountStatus::Banned);

        $report->resolveWithMemberStatus(Admin::factory()->create(), ReportStatus::Actioned, AccountStatus::Suspended);

        $fresh = $report->fresh();
        $this->assertSame(ReportStatus::Actioned, $fresh->status);
        $this->assertSame(AccountStatus::Banned, $fresh->reported->status);
    }
}
