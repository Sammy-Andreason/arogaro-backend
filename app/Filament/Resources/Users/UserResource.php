<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\RelationManagers\PhotosRelationManager;
use App\Filament\Resources\Users\RelationManagers\ReportsAgainstRelationManager;
use App\Filament\Resources\Users\Schemas\UserInfolist;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff view of app members. Members manage their own profiles in the app, so staff can only look and moderate: no create or edit.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Members';

    protected static ?string $modelLabel = 'member';

    /**
     * Unfinished members have no name yet (the accessor returns ""), so fall back to their phone.
     *
     * @param  User|null  $record
     */
    public static function getRecordTitle(?Model $record): ?string
    {
        if ($record === null) {
            return static::getModelLabel();
        }

        return filled($record->name) ? $record->name : $record->phone;
    }

    /**
     * Title for a member shown on another resource's page; null once the account is deleted, so callers show a placeholder.
     */
    public static function memberTitle(?User $member): ?string
    {
        return $member === null ? null : static::getRecordTitle($member);
    }

    /**
     * Link to a member's view page from another resource; null once the account is deleted.
     */
    public static function memberUrl(?User $member): ?string
    {
        return $member === null ? null : static::getUrl('view', ['record' => $member]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return UserInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            PhotosRelationManager::class,
            ReportsAgainstRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
        ];
    }
}
