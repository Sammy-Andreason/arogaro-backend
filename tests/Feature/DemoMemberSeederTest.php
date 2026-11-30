<?php

namespace Tests\Feature;

use App\Enums\Dzongkhag;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\DemoMemberSeeder;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoMemberSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_creates_members_in_every_dzongkhag(): void
    {
        $this->seed([InterestSeeder::class, DemoMemberSeeder::class]);

        $this->assertSame(68, User::count());

        $onboarded = User::whereNotNull('onboarded_at');

        foreach (Dzongkhag::cases() as $dzongkhag) {
            $this->assertTrue(
                (clone $onboarded)->where('home_dzongkhag', $dzongkhag)->exists(),
                "No onboarded member in {$dzongkhag->value}",
            );
        }

        $this->assertGreaterThanOrEqual(20, (clone $onboarded)->where('home_dzongkhag', Dzongkhag::Thimphu)->count());
        $this->assertSame(4, Report::where('status', ReportStatus::Open)->count());
    }
}
