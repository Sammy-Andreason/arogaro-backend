<?php

namespace App\Filament\Resources\Interests;

use App\Filament\Resources\Interests\Pages\ManageInterests;
use App\Models\Interest;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class InterestResource extends Resource
{
    protected static ?string $model = Interest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true)
                    ->rule(fn (?Interest $record): Closure => self::noCaseInsensitiveDuplicate($record)),
            ]);
    }

    /**
     * Refuse a name that matches another interest once case and extra spaces are ignored ("archery" vs "Archery"), on
     * any database: SQLite and Postgres compare case-sensitively, so the plain unique rule misses these.
     */
    private static function noCaseInsensitiveDuplicate(?Interest $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $taken = Interest::query()
                ->whereRaw('lower(name) = ?', [Str::lower(Str::squish((string) $value))])
                ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                ->exists();

            if ($taken) {
                $fail('This interest already exists.');
            }
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('users_count')
                    ->counts('users')
                    ->label('Members')
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription(fn (Interest $record): string => self::deleteDescription($record->users()->count(), isBulk: false)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->modalDescription(fn (Collection $records): string => self::deleteDescription(
                            User::query()->whereHas('interests', fn (Builder $query) => $query->whereKey($records->modelKeys()))->count(),
                            isBulk: true,
                        )),
                ]),
            ]);
    }

    /**
     * Delete confirmation text: how many members (each counted once) will have the interest taken off their profile.
     */
    private static function deleteDescription(int $memberCount, bool $isBulk): string
    {
        if ($memberCount === 0) {
            return $isBulk ? 'No members have these interests.' : 'No members have this interest.';
        }

        $members = $memberCount.' '.Str::plural('member', $memberCount);

        return $isBulk ? "{$members} will lose at least one of these interests." : "{$members} will lose this interest.";
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageInterests::route('/'),
        ];
    }
}
