<?php

namespace Tests\Feature\Filament\Pages;

use App\Filament\Pages\MatchWeights;
use App\Models\Admin;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MatchWeightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_form_is_filled_with_current_weights(): void
    {
        Setting::write(Setting::MATCH_WEIGHTS, ['purpose' => 40, 'interests' => 15]);

        Livewire::test(MatchWeights::class)
            ->assertOk()
            ->assertSchemaStateSet([
                'purpose' => 40,
                'interests' => 15,
                'language' => 15,
                'dzongkhag' => 15,
                'age' => 10,
                'qualification' => 5,
            ]);
    }

    public function test_save_persists_weights_that_total_100(): void
    {
        $weights = [
            'purpose' => 20,
            'interests' => 30,
            'language' => 20,
            'dzongkhag' => 10,
            'age' => 10,
            'qualification' => 10,
        ];

        Livewire::test(MatchWeights::class)
            ->fillForm($weights)
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Match weights saved');

        $this->assertSame($weights, Setting::matchWeights());
    }

    public function test_save_rejects_weights_not_totalling_100(): void
    {
        Livewire::test(MatchWeights::class)
            ->fillForm(['purpose' => 50])
            ->assertSee('120 / 100')
            ->call('save')
            ->assertHasFormErrors(['purpose'])
            ->assertSee('Weights must add up to 100 (currently 120).');

        $this->assertSame(config('matching.weights'), Setting::matchWeights());
        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }

    public function test_save_rejects_weights_totalling_under_100(): void
    {
        Livewire::test(MatchWeights::class)
            ->fillForm(['purpose' => 10])
            ->call('save')
            ->assertHasFormErrors(['purpose'])
            ->assertSee('Weights must add up to 100 (currently 80).');

        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }

    public function test_save_rejects_single_weight_over_100(): void
    {
        Livewire::test(MatchWeights::class)
            ->fillForm([
                'purpose' => 101,
                'interests' => 0,
                'language' => 0,
                'dzongkhag' => 0,
                'age' => 0,
                'qualification' => 0,
            ])
            ->call('save')
            ->assertHasFormErrors(['purpose' => 'max']);

        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }

    public function test_save_rejects_negative_weight(): void
    {
        Livewire::test(MatchWeights::class)
            ->fillForm(['purpose' => 40, 'qualification' => -5])
            ->call('save')
            ->assertHasFormErrors(['qualification']);

        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }

    public function test_save_rejects_non_integer_weight(): void
    {
        Livewire::test(MatchWeights::class)
            ->fillForm(['purpose' => 29.5, 'qualification' => 5.5])
            ->call('save')
            ->assertHasFormErrors(['purpose', 'qualification']);

        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }

    public function test_reset_restores_config_defaults(): void
    {
        Setting::write(Setting::MATCH_WEIGHTS, ['purpose' => 40, 'interests' => 15]);

        Livewire::test(MatchWeights::class)
            ->callAction('resetToDefaults')
            ->assertSchemaStateSet(config('matching.weights'))
            ->assertNotified('Match weights reset to defaults');

        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }
}
