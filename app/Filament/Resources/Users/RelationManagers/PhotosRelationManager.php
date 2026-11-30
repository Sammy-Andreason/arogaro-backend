<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Filament\Resources\Photos\Tables\PhotosTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/**
 * A member's photos in every status. Shares the review queue's table, so staff can approve or reject from here too.
 */
class PhotosRelationManager extends RelationManager
{
    protected static string $relationship = 'photos';

    public function table(Table $table): Table
    {
        return PhotosTable::configure($table->recordTitleAttribute('path'), forReviewQueue: false);
    }
}
