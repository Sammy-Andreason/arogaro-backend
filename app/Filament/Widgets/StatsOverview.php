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
     * These numbers move slowly; refresh once a minute instead of Filament's 5s default.
     */
    protected ?string $pollingInterval = '60s';

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        return [
            Stat::make('Members', User::discoverable()->count()),
            Stat::make('New sign-ups (7 days)', User::where('created_at', '>=', now()->subWeek())->count())
                ->description('All new accounts, including unfinished sign-ups'),
            Stat::make('Matches', UserMatch::count()),
            Stat::make('Open reports', Report::open()->count()),
            Stat::make('Photos to review', Photo::pending()->count()),
        ];
    }
}
