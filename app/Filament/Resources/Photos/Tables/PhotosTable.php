<?php

namespace App\Filament\Resources\Photos\Tables;

use App\Enums\PhotoStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\Photo;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PhotosTable
{
    /**
     * The review queue lists every member's photos and starts on the pending ones. Inside a member's Photos tab
     * ($forReviewQueue = false) the member column is hidden and every status shows.
     */
    public static function configure(Table $table, bool $forReviewQueue = true): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user', 'reviewer']))
            ->defaultSort($forReviewQueue ? 'created_at' : 'position')
            ->columns([
                ImageColumn::make('url')
                    ->label('Photo')
                    ->imageHeight(160),
                TextColumn::make('user.name')
                    ->label('Member')
                    ->placeholder('Not set')
                    ->url(fn (Photo $record): string => UserResource::getUrl('view', ['record' => $record->user]))
                    ->visible($forReviewQueue),
                TextColumn::make('position'),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('rejection_reason')
                    ->placeholder('—')
                    ->wrap()
                    ->visible(! $forReviewQueue),
                TextColumn::make('created_at')
                    ->label('Uploaded')
                    ->since()
                    ->sortable(),
                TextColumn::make('reviewer.name')
                    ->label('Reviewed by')
                    ->placeholder('Not yet'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(PhotoStatus::class)
                    ->default($forReviewQueue ? PhotoStatus::Pending->value : null),
            ])
            ->recordActions([
                Action::make('approve')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->successNotificationTitle('Photo approved')
                    ->visible(fn (Photo $record): bool => $record->status !== PhotoStatus::Approved)
                    ->action(function (Photo $record, Action $action): void {
                        $record->approve(auth('admin')->user());
                        $action->success();
                    }),
                Action::make('reject')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->modalHeading('Reject photo')
                    ->schema([
                        Textarea::make('rejection_reason')
                            ->label('Reason')
                            ->helperText('Shown to the member so they know what to fix.')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->successNotificationTitle('Photo rejected')
                    ->visible(fn (Photo $record): bool => $record->status !== PhotoStatus::Rejected)
                    ->action(function (Photo $record, array $data, Action $action): void {
                        $record->reject(auth('admin')->user(), $data['rejection_reason']);
                        $action->success();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approveSelected')
                        ->label('Approve selected')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->successNotificationTitle('Photos approved')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, BulkAction $action): void {
                            $admin = auth('admin')->user();
                            $records->each(fn (Photo $photo) => $photo->approve($admin));
                            $action->success();
                        }),
                ]),
            ]);
    }
}
