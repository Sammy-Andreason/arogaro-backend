<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\AccountStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * @property User $record
 */
class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verify')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (User $record): bool => ! $record->isVerified())
                ->action(function (User $record): void {
                    $record->markVerified();
                    $this->notifySuccess('Member verified');
                }),
            Action::make('revokeVerification')
                ->label('Revoke verification')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn (User $record): bool => $record->isVerified())
                ->action(function (User $record): void {
                    $record->revokeVerification();
                    $this->notifySuccess('Verification revoked');
                }),
            Action::make('suspend')
                ->icon(Heroicon::OutlinedPauseCircle)
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('The member is hidden from other members until reactivated.')
                ->visible(fn (User $record): bool => $record->status !== AccountStatus::Suspended)
                ->action(function (User $record): void {
                    $record->changeStatus(AccountStatus::Suspended);
                    $this->notifySuccess('Member suspended');
                }),
            Action::make('ban')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('The member is removed from discovery and cannot use the app.')
                ->visible(fn (User $record): bool => $record->status !== AccountStatus::Banned)
                ->action(function (User $record): void {
                    $record->changeStatus(AccountStatus::Banned);
                    $this->notifySuccess('Member banned');
                }),
            Action::make('reactivate')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (User $record): bool => $record->status !== AccountStatus::Active)
                ->action(function (User $record): void {
                    $record->changeStatus(AccountStatus::Active);
                    $this->notifySuccess('Member reactivated');
                }),
        ];
    }

    private function notifySuccess(string $title): void
    {
        Notification::make()->title($title)->success()->send();
    }
}
