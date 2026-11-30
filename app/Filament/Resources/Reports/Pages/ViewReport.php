<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Enums\AccountStatus;
use App\Enums\ReportStatus;
use App\Filament\Resources\Reports\ReportResource;
use App\Models\Admin;
use App\Models\Report;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * @property Report $record
 */
class ViewReport extends ViewRecord
{
    protected static string $resource = ReportResource::class;

    /**
     * Whether the report was open when this page last showed it. The resolve actions key off this rather than the
     * freshly loaded record, so a staff member acting from a stale tab is told the report was already resolved
     * instead of their click being silently dropped.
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
            $this->closeReportAction('dismiss', ReportStatus::Dismissed, null, Heroicon::OutlinedXCircle, 'gray', 'Report dismissed')
                ->modalDescription('Close the report without action against the member.'),
            $this->closeReportAction('suspendMember', ReportStatus::Actioned, AccountStatus::Suspended, Heroicon::OutlinedPauseCircle, 'warning', 'Member suspended')
                ->label('Suspend member')
                ->modalDescription('The member is hidden from other members until reactivated.')
                ->visible(fn (Report $record): bool => $this->wasOpenWhenShown
                    && $record->reported !== null
                    && $record->reported->status !== AccountStatus::Banned),
            $this->closeReportAction('banMember', ReportStatus::Actioned, AccountStatus::Banned, Heroicon::OutlinedNoSymbol, 'danger', 'Member banned')
                ->label('Ban member')
                ->modalDescription('The member is removed from discovery and cannot use the app.')
                ->visible(fn (Report $record): bool => $this->wasOpenWhenShown && $record->reported !== null),
        ];
    }

    /**
     * A header action that closes the report with the given outcome and, when given, moves the reported member to an
     * account status. The report is resolved first, so if another staff member got there first nothing else changes.
     */
    private function closeReportAction(string $name, ReportStatus $outcome, ?AccountStatus $memberStatus, BackedEnum $icon, string $color, string $successTitle): Action
    {
        return Action::make($name)
            ->icon($icon)
            ->color($color)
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
                $resolved = DB::transaction(function () use ($record, $data, $outcome, $memberStatus): bool {
                    try {
                        $record->resolve($this->currentAdmin(), $outcome, $data['resolution_note'] ?? null);
                    } catch (LogicException) {
                        return false;
                    }

                    if ($memberStatus !== null) {
                        $record->reported->changeStatus($memberStatus);
                    }

                    return true;
                });

                $this->wasOpenWhenShown = false;

                if (! $resolved) {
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
