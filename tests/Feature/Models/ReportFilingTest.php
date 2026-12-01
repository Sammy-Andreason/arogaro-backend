<?php

namespace Tests\Feature\Models;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReportFilingTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_report_is_open(): void
    {
        [$reporter, $reported] = User::factory()->count(2)->create()->all();

        $report = $reporter->report($reported->id, ReportReason::Scam, null);

        $this->assertTrue($report->wasRecentlyCreated);
        $this->assertSame(ReportStatus::Open, $report->fresh()->status);
        $this->assertSame($reporter->id, $report->reporter_id);
    }

    public function test_repeat_while_open_returns_the_same_report(): void
    {
        [$reporter, $reported] = User::factory()->count(2)->create()->all();

        $first = $reporter->report($reported->id, ReportReason::Scam, 'first');
        $second = $reporter->report($reported->id, ReportReason::Scam, 'second');

        $this->assertTrue($second->is($first));
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertSame('first', $second->details);
        $this->assertDatabaseCount('reports', 1);
    }

    public function test_different_reason_creates_a_new_report(): void
    {
        [$reporter, $reported] = User::factory()->count(2)->create()->all();

        $reporter->report($reported->id, ReportReason::Scam, null);
        $second = $reporter->report($reported->id, ReportReason::Harassment, null);

        $this->assertTrue($second->wasRecentlyCreated);
        $this->assertDatabaseCount('reports', 2);
    }

    public function test_new_report_after_resolution(): void
    {
        [$reporter, $reported] = User::factory()->count(2)->create()->all();
        Report::factory()->dismissed()->create([
            'reporter_id' => $reporter->id,
            'reported_id' => $reported->id,
            'reason' => ReportReason::Scam,
        ]);

        $report = $reporter->report($reported->id, ReportReason::Scam, null);

        $this->assertTrue($report->wasRecentlyCreated);
        $this->assertDatabaseCount('reports', 2);
    }

    public function test_also_block_blocks_in_the_same_call(): void
    {
        [$reporter, $reported] = User::factory()->count(2)->create()->all();

        $reporter->report($reported->id, ReportReason::Scam, null, true);

        $this->assertDatabaseHas('blocks', ['blocker_id' => $reporter->id, 'blocked_id' => $reported->id]);
    }

    public function test_cannot_report_yourself_or_an_unknown_member(): void
    {
        $member = User::factory()->create();

        foreach ([[$member->id, "You can't report yourself."], [999999, "This member isn't available."]] as [$id, $message]) {
            try {
                $member->report($id, ReportReason::Other, 'x');
                $this->fail('Expected a ValidationException.');
            } catch (ValidationException $e) {
                $this->assertSame([$message], $e->errors()['member_id']);
            }
        }

        $this->assertDatabaseCount('reports', 0);
    }
}
