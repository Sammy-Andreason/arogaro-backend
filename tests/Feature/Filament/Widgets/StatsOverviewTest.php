<?php

namespace Tests\Feature\Filament\Widgets;

use App\Filament\Widgets\StatsOverview;
use App\Models\Admin;
use App\Models\Photo;
use App\Models\Report;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StatsOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_stats_show_open_reports_and_pending_photos(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        Report::factory()->count(2)->create();
        Report::factory()->dismissed()->create();
        Photo::factory()->count(3)->create();
        Photo::factory()->approved()->create();

        Livewire::test(StatsOverview::class)
            ->assertOk()
            ->assertSee(['Open reports', 'Photos to review']);

        $values = array_map(
            fn (Stat $stat): mixed => $stat->getValue(),
            (fn (): array => $this->getStats())->call(new StatsOverview),
        );

        $this->assertSame(2, $values[3]);
        $this->assertSame(3, $values[4]);
    }
}
