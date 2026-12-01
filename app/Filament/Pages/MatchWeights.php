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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
     * Label and helper text per weight, taken from the "Rule" column of docs/mvp-matchmaking.md.
     *
     * @var array<string, array{label: string, rule: string}>
     */
    private const array SIGNALS = [
        'purpose' => ['label' => 'Same purpose', 'rule' => 'Full points if identical. Half if they differ and one is "Open to chat". Otherwise 0.'],
        'interests' => ['label' => 'Shared interests', 'rule' => 'Jaccard overlap: shared ÷ combined.'],
        'language' => ['label' => 'Shared language', 'rule' => 'Full points if at least one language in common.'],
        'dzongkhag' => ['label' => 'Same dzongkhag', 'rule' => 'Full points if both have the same home dzongkhag.'],
        'age' => ['label' => 'Age fit', 'rule' => 'Full points at the middle of the member\'s preferred age range, half points at either edge.'],
        'qualification' => ['label' => 'Qualification', 'rule' => 'Full points if the same, half if one level apart.'],
    ];

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public function mount(): void
    {
        $this->form->fill(Setting::matchWeights());
    }

    public function form(Schema $schema): Schema
    {
        $keys = array_keys(config('matching.weights'));

        return $schema
            ->statePath('data')
            ->columns(2)
            ->components([
                ...array_map(
                    fn (string $key): TextInput => TextInput::make($key)
                        ->label(self::SIGNALS[$key]['label'] ?? Str::headline($key))
                        ->helperText(self::SIGNALS[$key]['rule'] ?? null)
                        ->required()
                        ->integer()
                        ->minValue(0)
                        ->maxValue(100)
                        ->suffix('points')
                        ->live(onBlur: true),
                    $keys,
                ),
                TextEntry::make('total')
                    ->label('Total')
                    ->state(fn (Get $get): string => Setting::totalOf(
                        array_combine($keys, array_map(fn (string $key): mixed => $get($key), $keys)),
                    ).' / 100'),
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

    /**
     * The model keys its errors by weight name, or `weights` for the total; the total error is shown under the first field.
     *
     * @throws ValidationException
     */
    public function save(): void
    {
        $weights = $this->form->getState();

        try {
            Setting::writeMatchWeights($weights);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $key): array => [
                    'data.'.($key === 'weights' ? array_key_first(config('matching.weights')) : $key) => $messages,
                ])
                ->all());
        }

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
}
