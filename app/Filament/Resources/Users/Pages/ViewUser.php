<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\AccountStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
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
            $this->statusAction('suspend', AccountStatus::Suspended, 'Member suspended')
                ->visible(fn (User $record): bool => $record->status === AccountStatus::Active),
            $this->statusAction('ban', AccountStatus::Banned, 'Member banned')
                ->visible(fn (User $record): bool => $record->status !== AccountStatus::Banned),
            $this->statusAction('reactivate', AccountStatus::Active, 'Member reactivated')
                ->visible(fn (User $record): bool => $record->status !== AccountStatus::Active),
        ];
    }

    /**
     * A confirmed header action that moves the member to the given account status. Icon, colour and confirmation text
     * come from the status, so the report review actions match.
     */
    private function statusAction(string $name, AccountStatus $status, string $successTitle): Action
    {
        return Action::make($name)
            ->icon($status->getIcon())
            ->color($status->getColor())
            ->requiresConfirmation()
            ->modalDescription($status->moderationDescription())
            ->successNotificationTitle($successTitle)
            ->action(function (User $record, Action $action) use ($status): void {
                $record->changeStatus($status);
                $action->success();
            });
    }
}
