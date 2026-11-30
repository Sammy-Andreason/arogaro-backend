<?php

namespace Tests\Feature\Filament\Widgets;

use App\Filament\Widgets\StatsOverview;
use App\Models\Admin;
use App\Models\Photo;
use App\Models\Report;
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
            ->assertSee('Open reports')
            ->assertSeeInOrder(['Open reports', '2'])
            ->assertSee('Photos to review')
            ->assertSeeInOrder(['Photos to review', '3']);
    }
}
