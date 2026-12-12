<?php

namespace App\Filament\Resources\Reports\Schemas;

use App\Filament\Resources\Users\UserResource;
use App\Models\Report;
use App\Models\User;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ReportInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                self::detailsSection(),
                self::resolutionSection(),
                self::memberSection('reported', 'Reported member'),
                self::memberSection('reporter', 'Reported by'),
                self::conversationSection(),
            ]);
    }

    /**
     * The messages between the two members, read-only, so staff can judge the report. Shown even when a block hides
     * the conversation from the members themselves.
     */
    private static function conversationSection(): Section
    {
        return Section::make('Conversation')
            ->columnSpanFull()
            ->schema([
                View::make('filament.reports.conversation')
                    ->viewData(fn (Report $record): array => ['messages' => $record->conversation()]),
            ]);
    }

    private static function detailsSection(): Section
    {
        return Section::make('Report')
            ->columns(2)
            ->schema([
                TextEntry::make('reason')
                    ->badge(),
                TextEntry::make('created_at')
                    ->label('Filed')
                    ->dateTime(),
                TextEntry::make('details')
                    ->placeholder('No details given')
                    ->columnSpanFull(),
            ]);
    }

    private static function resolutionSection(): Section
    {
        return Section::make('Resolution')
            ->columns(2)
            ->schema([
                TextEntry::make('status')
                    ->badge(),
                TextEntry::make('resolver.name')
                    ->label('Resolved by')
                    ->placeholder('Not yet'),
                TextEntry::make('resolved_at')
                    ->label('Resolved')
                    ->dateTime()
                    ->placeholder('Not yet'),
                TextEntry::make('resolution_note')
                    ->label('Note')
                    ->placeholder('—')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * One side of the report. A deleted account nulls the relation, so every entry falls back to a placeholder.
     *
     * @param  'reported'|'reporter'  $relation
     */
    private static function memberSection(string $relation, string $heading): Section
    {
        $member = fn (Report $record): ?User => $record->{$relation};

        return Section::make($heading)
            ->columns(2)
            ->schema([
                TextEntry::make("{$relation}.name")
                    ->label('Name')
                    ->state(fn (Report $record): ?string => UserResource::memberTitle($member($record)))
                    ->placeholder('Deleted member')
                    ->url(fn (Report $record): ?string => UserResource::memberUrl($member($record))),
                TextEntry::make("{$relation}.phone")
                    ->label('Phone')
                    ->placeholder('—'),
                TextEntry::make("{$relation}.status")
                    ->label('Account status')
                    ->badge()
                    ->placeholder('—'),
                TextEntry::make("{$relation}_reports_against")
                    ->label('Reports against')
                    ->state(fn (Report $record): ?int => $member($record)?->reportsAgainst()->count())
                    ->placeholder('—'),
            ]);
    }
}
