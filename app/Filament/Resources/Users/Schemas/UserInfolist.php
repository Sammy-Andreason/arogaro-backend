<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Gender;
use App\Enums\SwipeAction;
use App\Models\User;
use App\Models\UserMatch;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                self::profileSection(),
                self::preferencesSection(),
                self::activitySection(),
            ]);
    }

    private static function profileSection(): Section
    {
        return Section::make('Profile')
            ->columnSpanFull()
            ->columns(3)
            ->schema([
                ImageEntry::make('primaryPhoto.url')
                    ->label('Photo')
                    ->placeholder('No approved photo'),
                TextEntry::make('name')
                    ->placeholder('Not set'),
                TextEntry::make('phone'),
                TextEntry::make('email')
                    ->placeholder('—'),
                TextEntry::make('birthday')
                    ->date()
                    ->placeholder('—'),
                TextEntry::make('age')
                    ->placeholder('—'),
                TextEntry::make('zodiacSign')
                    ->label('Zodiac')
                    ->state(fn (User $record) => $record->zodiacSign)
                    ->placeholder('—'),
                TextEntry::make('gender')
                    ->placeholder('—'),
                TextEntry::make('home_dzongkhag')
                    ->label('Home dzongkhag')
                    ->placeholder('—'),
                TextEntry::make('purpose')
                    ->placeholder('—'),
                TextEntry::make('qualification')
                    ->placeholder('—'),
                TextEntry::make('languages')
                    ->badge()
                    ->placeholder('—'),
                TextEntry::make('interests.name')
                    ->label('Interests')
                    ->badge()
                    ->placeholder('—'),
                TextEntry::make('status')
                    ->badge(),
                IconEntry::make('verified')
                    ->state(fn (User $record): bool => $record->isVerified())
                    ->boolean(),
                TextEntry::make('onboarded_at')
                    ->label('Onboarded')
                    ->dateTime()
                    ->placeholder('Not finished'),
                TextEntry::make('last_active_at')
                    ->label('Last active')
                    ->since()
                    ->placeholder('Never'),
                TextEntry::make('created_at')
                    ->label('Joined')
                    ->dateTime(),
                TextEntry::make('bio')
                    ->placeholder('—')
                    ->columnSpanFull(),
            ]);
    }

    private static function preferencesSection(): Section
    {
        return Section::make('Preferences')
            ->columnSpan(2)
            ->columns(3)
            ->schema([
                TextEntry::make('age_range')
                    ->label('Age range')
                    ->state(fn (User $record): string => "{$record->preferred_age_min}–{$record->preferred_age_max}"),
                TextEntry::make('preferred_dzongkhags')
                    ->label('Dzongkhags')
                    ->badge()
                    ->placeholder('—'),
                TextEntry::make('interested_in')
                    ->label('Interested in')
                    ->state(fn (User $record): array => array_map(
                        fn (Gender $gender): string => $gender->getLabel(),
                        $record->interestedInGenders(),
                    ))
                    ->badge()
                    ->placeholder('—'),
            ]);
    }

    private static function activitySection(): Section
    {
        return Section::make('Activity')
            ->columnSpan(1)
            ->columns(2)
            ->schema([
                TextEntry::make('likes_given')
                    ->label('Likes given')
                    ->state(fn (User $record): int => $record->swipesGiven()->where('action', SwipeAction::Like)->count()),
                TextEntry::make('likes_received')
                    ->label('Likes received')
                    ->state(fn (User $record): int => $record->swipesReceived()->where('action', SwipeAction::Like)->count()),
                TextEntry::make('matches')
                    ->state(fn (User $record): int => UserMatch::involving($record)->count()),
                TextEntry::make('open_reports')
                    ->label('Open reports against')
                    ->state(fn (User $record): int => $record->reportsAgainst()->open()->count())
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
            ]);
    }
}
