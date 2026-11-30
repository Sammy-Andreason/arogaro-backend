<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Enums\AccountStatus;
use App\Enums\ReportStatus;
use App\Filament\Resources\Reports\ReportResource;
use App\Models\Admin;
use App\Models\Report;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * @property Report $record
 */
class ViewReport extends ViewRecord
{
    protected static string $resource = ReportResource::class;

    /**
     * Whether the report was open when this page last showed it. Livewire reloads the record on every request and
     * Filament silently drops clicks on hidden actions, so keying visibility off the fresh record would make a click
     * from a stale tab (another staff member already resolved the report) do nothing with no feedback. Keying it off
     * this flag lets that click reach Report::resolve(), which refuses atomically, and the staff member sees a
     * danger notification instead. Cleared after every run, won or lost.
     */
    #[Locked]
    public bool $wasOpenWhenShown = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->wasOpenWhenShown = $this->record->isOpen();
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->closeReportAction(name: 'dismiss', outcome: ReportStatus::Dismissed, successTitle: 'Report dismissed')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('gray')
                ->modalDescription('Close the report without action against the member.'),
            $this->closeReportAction(name: 'suspendMember', outcome: ReportStatus::Actioned, successTitle: 'Member suspended', memberStatus: AccountStatus::Suspended)
                ->label('Suspend member')
                ->visible(fn (Report $record): bool => $this->wasOpenWhenShown
                    && $record->reported !== null
                    && $record->reported->status !== AccountStatus::Banned),
            $this->closeReportAction(name: 'banMember', outcome: ReportStatus::Actioned, successTitle: 'Member banned', memberStatus: AccountStatus::Banned)
                ->label('Ban member')
                ->visible(fn (Report $record): bool => $this->wasOpenWhenShown && $record->reported !== null),
        ];
    }

    /**
     * A confirmed header action that closes the report with the given outcome and, when given, moves the reported
     * member to an account status (taking that status's icon, colour and confirmation text). A report someone else
     * already resolved shows the failure notification and changes nothing.
     */
    private function closeReportAction(string $name, ReportStatus $outcome, string $successTitle, ?AccountStatus $memberStatus = null): Action
    {
        return Action::make($name)
            ->when($memberStatus !== null, fn (Action $action): Action => $action
                ->icon($memberStatus->getIcon())
                ->color($memberStatus->getColor())
                ->modalDescription($memberStatus->moderationDescription()))
            ->requiresConfirmation()
            ->schema([
                Textarea::make('resolution_note')
                    ->label('Note')
                    ->helperText('Optional. Only staff see this.')
                    ->maxLength(1000),
            ])
            ->successNotificationTitle($successTitle)
            ->failureNotificationTitle('This report was already resolved')
            ->visible(fn (): bool => $this->wasOpenWhenShown)
            ->action(function (Report $record, array $data, Action $action) use ($outcome, $memberStatus): void {
                $this->wasOpenWhenShown = false;

                try {
                    $record->resolveWithMemberStatus($this->currentAdmin(), $outcome, $memberStatus, $data['resolution_note'] ?? null);
                } catch (LogicException) {
                    $record->refresh();
                    $action->failure();

                    return;
                }

                $action->success();
            });
    }

    private function currentAdmin(): Admin
    {
        return Filament::auth()->user();
    }
}
