<?php

namespace Tests\Feature\Models;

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
}
