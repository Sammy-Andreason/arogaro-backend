<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Lets staff tune the match score weights without a deploy.
 *
 * @property-read Schema $form
 */
class MatchWeights extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Matching';

    protected static ?string $title = 'Match weights';

    /**
     * Helper text per weight, taken from the "Rule" column of docs/mvp-matchmaking.md.
     *
     * @var array<string, array{label: string, rule: string}>
     */
    private const array SIGNALS = [
        'purpose' => ['label' => 'Same purpose', 'rule' => 'Full points if identical. Half if one is "Open to chat". Otherwise 0.'],
        'interests' => ['label' => 'Shared interests', 'rule' => 'Jaccard overlap: shared ÷ combined.'],
        'language' => ['label' => 'Shared language', 'rule' => 'Full points if at least one language in common.'],
        'dzongkhag' => ['label' => 'Same dzongkhag', 'rule' => 'Full points if both have the same home dzongkhag.'],
        'age' => ['label' => 'Age fit', 'rule' => "Full points near the middle of A's range, tapering to the edges."],
        'qualification' => ['label' => 'Qualification', 'rule' => 'Full points if the same, half if one level apart.'],
    ];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(Setting::matchWeights());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(2)
            ->components([
                ...array_map(
                    fn (string $key, array $signal): TextInput => TextInput::make($key)
                        ->label($signal['label'])
                        ->helperText($signal['rule'])
                        ->required()
                        ->integer()
                        ->minValue(0)
                        ->maxValue(100)
                        ->suffix('points')
                        ->live(debounce: 500),
                    array_keys(self::SIGNALS),
                    self::SIGNALS,
                ),
                TextEntry::make('total')
                    ->label('Total')
                    ->state(fn (Get $get): string => $this->sumOf(array_map(
                        fn (string $key): mixed => $get($key),
                        array_keys(self::SIGNALS),
                    )).' / 100'),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Save')
                                ->submit('save'),
                        ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        /** @var array<string, int> $weights */
        $weights = array_map('intval', $this->form->getState());
        $total = array_sum($weights);

        if ($total !== 100) {
            $this->addError('data.purpose', "Weights must add up to 100 (currently {$total}).");

            return;
        }

        Setting::write(Setting::MATCH_WEIGHTS, $weights);

        Notification::make()
            ->success()
            ->title('Match weights saved')
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetToDefaults')
                ->label('Reset to defaults')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('The staff override is removed and the weights from config are used again.')
                ->successNotificationTitle('Match weights reset to defaults')
                ->action(function (Action $action): void {
                    Setting::forget(Setting::MATCH_WEIGHTS);
                    $this->form->fill(Setting::matchWeights());
                    $action->success();
                }),
        ];
    }

    /**
     * Sum the weights entered so far, treating blank or non-numeric inputs as 0.
     *
     * @param  array<int, mixed>  $values
     */
    private function sumOf(array $values): int|float
    {
        return array_sum(array_map(
            fn (mixed $value): int|float => is_numeric($value) ? $value + 0 : 0,
            $values,
        ));
    }
}
