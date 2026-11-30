<?php

namespace App\Filament\Widgets;

use App\Models\Photo;
use App\Models\Report;
use App\Models\User;
use App\Models\UserMatch;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        return [
            Stat::make('Members', User::discoverable()->count()),
            Stat::make('New this week', User::where('created_at', '>=', now()->subWeek())->count()),
            Stat::make('Matches', UserMatch::count()),
            Stat::make('Open reports', Report::open()->count()),
            Stat::make('Photos to review', Photo::pending()->count()),
        ];
    }
}
