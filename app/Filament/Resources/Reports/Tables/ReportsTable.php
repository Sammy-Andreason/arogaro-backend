<?php

namespace App\Filament\Resources\Reports\Tables;

use App\Enums\ReportStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\Report;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportsTable
{
    /**
     * The queue starts on open reports, oldest first, so nothing waits forever.
     */
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'reporter',
                'reported' => fn (BelongsTo $reported): BelongsTo => $reported->withCount('reportsAgainst'),
            ]))
            ->defaultSort('created_at')
            ->columns([
                TextColumn::make('reported.name')
                    ->label('Reported member')
                    ->state(fn (Report $record): ?string => $record->reported === null ? null : UserResource::getRecordTitle($record->reported))
                    ->placeholder('Deleted member')
                    ->url(fn (Report $record): ?string => $record->reported === null ? null : UserResource::getUrl('view', ['record' => $record->reported])),
                TextColumn::make('reporter.name')
                    ->label('Reported by')
                    ->state(fn (Report $record): ?string => $record->reporter === null ? null : UserResource::getRecordTitle($record->reporter))
                    ->placeholder('Deleted member'),
                TextColumn::make('reason')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Filed')
                    ->since()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('reported.reports_against_count')
                    ->label('Reports against member')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(ReportStatus::class)
                    ->default(ReportStatus::Open->value),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
