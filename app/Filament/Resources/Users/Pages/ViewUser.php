<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\AccountStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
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
                ->successNotificationTitle('Member verified')
                ->visible(fn (User $record): bool => ! $record->isVerified())
                ->action(function (User $record, Action $action): void {
                    $record->markVerified();
                    $action->success();
                }),
            Action::make('revokeVerification')
                ->label('Revoke verification')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('gray')
                ->requiresConfirmation()
                ->successNotificationTitle('Verification revoked')
                ->visible(fn (User $record): bool => $record->isVerified())
                ->action(function (User $record, Action $action): void {
                    $record->revokeVerification();
                    $action->success();
                }),
            $this->statusAction('suspend', AccountStatus::Suspended, Heroicon::OutlinedPauseCircle, 'warning', 'Member suspended')
                ->modalDescription('The member is hidden from other members until reactivated.')
                ->visible(fn (User $record): bool => $record->status === AccountStatus::Active),
            $this->statusAction('ban', AccountStatus::Banned, Heroicon::OutlinedNoSymbol, 'danger', 'Member banned')
                ->modalDescription('The member is removed from discovery and cannot use the app.')
                ->visible(fn (User $record): bool => $record->status !== AccountStatus::Banned),
            $this->statusAction('reactivate', AccountStatus::Active, Heroicon::OutlinedArrowPath, 'success', 'Member reactivated')
                ->visible(fn (User $record): bool => $record->status !== AccountStatus::Active),
        ];
    }

    /**
     * A confirmed header action that moves the member to the given account status.
     */
    private function statusAction(string $name, AccountStatus $status, BackedEnum $icon, string $color, string $successTitle): Action
    {
        return Action::make($name)
            ->icon($icon)
            ->color($color)
            ->requiresConfirmation()
            ->successNotificationTitle($successTitle)
            ->action(function (User $record, Action $action) use ($status): void {
                $record->changeStatus($status);
                $action->success();
            });
    }
}
