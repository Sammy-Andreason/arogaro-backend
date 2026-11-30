<?php

namespace App\Filament\Resources\Users\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Read-only list of a member's photos. Reviewing them happens in the photo moderation queue.
 */
class PhotosRelationManager extends RelationManager
{
    protected static string $relationship = 'photos';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('path')
            ->defaultSort('position')
            ->columns([
                ImageColumn::make('url')
                    ->label('Photo'),
                TextColumn::make('position'),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('rejection_reason')
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('reviewed_at')
                    ->label('Reviewed')
                    ->since()
                    ->placeholder('Not yet'),
            ]);
    }
}
