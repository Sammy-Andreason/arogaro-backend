<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\AccountStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * @property User $record
 */
class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    /**
     * The member's status when this page last showed it. Livewire reloads the record on every request and Filament
     * silently drops clicks on hidden actions, so keying the status actions' visibility off the fresh record would make
     * a click from a stale tab (another staff member already changed the status) do nothing with no feedback. Keying it
     * off this snapshot lets the click run, and the action warns instead of changing anything. Re-synced after every run.
     */
    #[Locked]
    public ?AccountStatus $statusWhenShown = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->statusWhenShown = $this->record->status;
    }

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
                ->visible(fn (): bool => $this->statusWhenShown === AccountStatus::Active),
            $this->statusAction('ban', AccountStatus::Banned, 'Member banned')
                ->visible(fn (): bool => $this->statusWhenShown !== AccountStatus::Banned),
            $this->statusAction('reactivate', AccountStatus::Active, 'Member reactivated')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => $this->statusWhenShown !== AccountStatus::Active),
        ];
    }

    /**
     * A confirmed header action that moves the member to the given account status. Icon, colour and confirmation text
     * come from the status, so the report review actions match. When the member already has that status, or is banned
     * and the action would suspend them, it warns with the member's current status and changes nothing.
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
                $changed = $record->status !== $status && $record->changeStatus($status);
                $this->statusWhenShown = $record->status;

                if (! $changed) {
                    Notification::make()
                        ->warning()
                        ->title('Member is already '.Str::lower($record->status->getLabel()))
                        ->send();

                    return;
                }

                $action->success();
            });
    }
}
