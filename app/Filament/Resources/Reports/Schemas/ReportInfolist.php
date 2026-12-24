<?php

namespace App\Filament\Resources\Reports\Schemas;

use App\Enums\MessageType;
use App\Filament\Resources\Users\UserResource;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Illuminate\Database\Eloquent\Collection;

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
     * the conversation from the members themselves. Filament reads the state many times per render, hence `once()`.
     */
    private static function conversationSection(): Section
    {
        return Section::make('Conversation')
            ->columnSpanFull()
            ->schema([
                RepeatableEntry::make('conversation')
                    ->hiddenLabel()
                    ->state(fn (Report $record): Collection => once(fn (): Collection => $record->conversation()))
                    ->placeholder('These members have no messages.')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('sender.name')
                            ->hiddenLabel()
                            ->weight(FontWeight::Bold),
                        TextEntry::make('created_at')
                            ->hiddenLabel()
                            ->dateTime()
                            ->color('gray'),
                        TextEntry::make('body')
                            ->hiddenLabel()
                            ->visible(fn (Message $record): bool => $record->type === MessageType::Text)
                            ->columnSpanFull(),
                        ImageEntry::make('image')
                            ->hiddenLabel()
                            ->visible(fn (Message $record): bool => $record->type === MessageType::Image)
                            ->state(fn (Message $record): string => route('filament.admin.messages.media', $record))
                            ->url(fn (Message $record): string => route('filament.admin.messages.media', $record))
                            ->openUrlInNewTab()
                            ->imageHeight('12rem')
                            ->columnSpanFull(),
                        TextEntry::make('voice_note')
                            ->hiddenLabel()
                            ->visible(fn (Message $record): bool => $record->type === MessageType::Voice)
                            ->state(fn (Message $record): string => sprintf('Voice note (%d:%02d)', intdiv((int) $record->duration, 60), (int) $record->duration % 60))
                            ->url(fn (Message $record): string => route('filament.admin.messages.media', $record))
                            ->openUrlInNewTab()
                            ->color('primary')
                            ->columnSpanFull(),
                    ]),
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
