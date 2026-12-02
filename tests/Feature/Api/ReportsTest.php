<?php

namespace Tests\Feature\Api;

use App\Enums\AccountStatus;
use App\Enums\ReportReason;
use App\Models\Block;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $payload
     */
    private function report(User $member, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->tokenFor($member))->postJson(route('reports.store'), $payload);
    }

    private const KEYS = ['id', 'member_id', 'reason', 'status', 'created_at', 'blocked'];

    public function test_requires_token(): void
    {
        $this->postJson(route('reports.store'), ['member_id' => 1])->assertUnauthorized();
    }

    public function test_unfinished_member_gets_409(): void
    {
        $member = User::factory()->unfinished()->create();

        $this->report($member, ['member_id' => 1])
            ->assertConflict()
            ->assertExactJson(['message' => 'Finish your profile first.']);
    }

    public function test_files_report_visible_to_staff(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();

        $response = $this->report($member, ['member_id' => $other->id, 'reason' => 'scam', 'details' => 'Asked for money'])
            ->assertCreated();

        $data = $response->json('data');
        $this->assertEqualsCanonicalizing(self::KEYS, array_keys($data));
        $this->assertSame('open', $data['status']);
        $this->assertFalse($data['blocked']);
        $this->assertSame('scam', $data['reason']);
        $this->assertSame($other->id, $data['member_id']);

        $report = Report::open()->sole();
        $this->assertSame($member->id, $report->reporter_id);
        $this->assertSame($report->created_at->toIso8601String(), $data['created_at']);
    }

    public function test_report_and_block(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();

        $this->report($member, ['member_id' => $other->id, 'reason' => 'harassment', 'block' => true])
            ->assertCreated()
            ->assertJsonPath('data.blocked', true);

        $this->assertDatabaseHas('blocks', ['blocker_id' => $member->id, 'blocked_id' => $other->id]);
    }

    public function test_repeat_returns_200_and_no_duplicate(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $payload = ['member_id' => $other->id, 'reason' => 'scam'];

        $first = $this->report($member, $payload)->assertCreated();
        $second = $this->report($member, $payload)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertEqualsCanonicalizing(self::KEYS, array_keys($second->json('data')));
        $this->assertDatabaseCount('reports', 1);
    }

    public function test_different_reason_creates_a_new_report(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();

        $this->report($member, ['member_id' => $other->id, 'reason' => 'scam'])->assertCreated();
        $this->report($member, ['member_id' => $other->id, 'reason' => 'harassment'])->assertCreated();

        $this->assertDatabaseCount('reports', 2);
    }

    public function test_repeat_with_block_flag_still_blocks(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $payload = ['member_id' => $other->id, 'reason' => 'scam'];

        $this->report($member, $payload)->assertCreated()->assertJsonPath('data.blocked', false);
        $this->report($member, $payload + ['block' => true])->assertOk()->assertJsonPath('data.blocked', true);

        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseHas('blocks', ['blocker_id' => $member->id, 'blocked_id' => $other->id]);
    }

    public function test_blocked_is_true_when_already_blocking_without_flag(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        Block::factory()->create(['blocker_id' => $member->id, 'blocked_id' => $other->id]);

        $this->report($member, ['member_id' => $other->id, 'reason' => 'scam'])
            ->assertCreated()
            ->assertJsonPath('data.blocked', true);
    }

    /**
     * @param  callable(User, User): void  $prepare
     */
    #[DataProvider('unseeableTargets')]
    public function test_can_report_member_you_cannot_see(callable $prepare): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $prepare($member, $other);

        $this->report($member, ['member_id' => $other->id, 'reason' => 'scam'])->assertCreated();

        $this->assertDatabaseHas('reports', ['reporter_id' => $member->id, 'reported_id' => $other->id]);
    }

    /**
     * @return array<string, array{callable}>
     */
    public static function unseeableTargets(): array
    {
        return [
            'you blocked them' => [fn (User $member, User $other) => Block::factory()->create(['blocker_id' => $member->id, 'blocked_id' => $other->id])],
            'they blocked you' => [fn (User $member, User $other) => Block::factory()->create(['blocker_id' => $other->id, 'blocked_id' => $member->id])],
            'they are banned' => [fn (User $member, User $other) => $other->changeStatus(AccountStatus::Banned)],
        ];
    }

    /**
     * @param  callable(User): array<string, mixed>  $payload
     */
    #[DataProvider('invalidInput')]
    public function test_validates_input(callable $payload, string $field, string $message): void
    {
        $member = User::factory()->create();

        $response = $this->report($member, $payload($member))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        if ($message !== '') {
            $this->assertSame([$message], $response->json("errors.$field"));
        }

        $this->assertDatabaseCount('reports', 0);
    }

    /**
     * @return array<string, array{callable, string, string}>
     */
    public static function invalidInput(): array
    {
        $valid = fn (User $member, array $override = []) => $override + ['member_id' => User::factory()->create()->id, 'reason' => 'scam'];

        return [
            'unknown reason' => [fn (User $m) => $valid($m, ['reason' => 'rude']), 'reason', ''],
            'missing reason' => [fn (User $m) => ['member_id' => User::factory()->create()->id], 'reason', ''],
            'other without details' => [fn (User $m) => $valid($m, ['reason' => 'other']), 'details', 'Tell us what happened.'],
            'details too long' => [fn (User $m) => $valid($m, ['details' => str_repeat('a', 1001)]), 'details', ''],
            'yourself' => [fn (User $m) => $valid($m, ['member_id' => $m->id]), 'member_id', "You can't report yourself."],
            'yourself with a plus sign' => [fn (User $m) => $valid($m, ['member_id' => '+'.$m->id]), 'member_id', "You can't report yourself."],
            'unknown member' => [fn (User $m) => $valid($m, ['member_id' => 999999]), 'member_id', "This member isn't available."],
            'missing member' => [fn (User $m) => ['reason' => 'scam'], 'member_id', ''],
        ];
    }

    public function test_reports_are_throttled_per_hour(): void
    {
        config(['safety.reports_per_hour' => 2]);
        $member = User::factory()->create();
        $others = User::factory()->count(3)->create();

        $this->report($member, ['member_id' => $others->first()->id, 'reason' => 'scam'])->assertCreated();
        $this->report($member, ['member_id' => $others->first()->id, 'reason' => 'rude'])->assertUnprocessable();

        $this->report($member, ['member_id' => $others->last()->id, 'reason' => 'scam'])->assertTooManyRequests();
    }

    public function test_response_has_no_staff_fields(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        Report::factory()->create([
            'reporter_id' => $member->id,
            'reported_id' => $other->id,
            'reason' => ReportReason::Scam,
            'resolution_note' => 'secret',
        ]);

        $data = $this->report($member, ['member_id' => $other->id, 'reason' => 'scam'])->assertOk()->json('data');

        $this->assertEqualsCanonicalizing(self::KEYS, array_keys($data));
    }
}
