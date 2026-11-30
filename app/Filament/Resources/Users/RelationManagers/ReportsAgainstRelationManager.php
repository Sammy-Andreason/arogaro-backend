<?php

namespace App\Filament\Resources\Users\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only list of reports other members have filed against this member.
 */
class ReportsAgainstRelationManager extends RelationManager
{
    protected static string $relationship = 'reportsAgainst';

    protected static ?string $title = 'Reports against';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('reporter'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reason')
                    ->badge(),
                TextColumn::make('reporter.phone')
                    ->label('Reported by')
                    ->placeholder('Deleted member'),
                TextColumn::make('details')
                    ->placeholder('—')
                    ->limit(60)
                    ->wrap(),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Filed')
                    ->since(),
            ]);
    }
}
