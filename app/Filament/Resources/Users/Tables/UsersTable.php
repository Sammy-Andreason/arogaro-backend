<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\AccountStatus;
use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('primaryPhoto'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('primaryPhoto.url')
                    ->label('Photo')
                    ->circular(),
                TextColumn::make('name')
                    ->searchable(['first_name', 'middle_name', 'last_name'])
                    ->placeholder('Not set'),
                TextColumn::make('phone')
                    ->searchable(),
                TextColumn::make('age')
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('birthday', $direction === 'asc' ? 'desc' : 'asc')),
                TextColumn::make('gender')
                    ->placeholder('—'),
                TextColumn::make('home_dzongkhag')
                    ->label('Home dzongkhag')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->badge(),
                IconColumn::make('verified')
                    ->state(fn (User $record): bool => $record->isVerified())
                    ->boolean(),
                IconColumn::make('onboarded')
                    ->state(fn (User $record): bool => $record->isOnboarded())
                    ->boolean(),
                TextColumn::make('last_active_at')
                    ->label('Last active')
                    ->since()
                    ->placeholder('Never')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(AccountStatus::class),
                SelectFilter::make('gender')
                    ->options(Gender::class),
                SelectFilter::make('home_dzongkhag')
                    ->label('Home dzongkhag')
                    ->options(Dzongkhag::class),
                TernaryFilter::make('verified_at')
                    ->label('Verified')
                    ->nullable(),
                TernaryFilter::make('onboarded_at')
                    ->label('Onboarded')
                    ->nullable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
