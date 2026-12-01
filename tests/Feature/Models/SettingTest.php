<?php

namespace Tests\Feature\Models;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_match_weights_fall_back_to_config_defaults(): void
    {
        $this->assertSame([
            'purpose' => 30,
            'interests' => 25,
            'language' => 15,
            'dzongkhag' => 15,
            'age' => 10,
            'qualification' => 5,
        ], Setting::matchWeights());
    }

    public function test_match_weights_prefer_stored_override_and_ignore_unknown_keys(): void
    {
        Setting::write(Setting::MATCH_WEIGHTS, ['purpose' => 40, 'interests' => 15, 'bogus' => 9]);

        $this->assertSame([
            'purpose' => 40,
            'interests' => 15,
            'language' => 15,
            'dzongkhag' => 15,
            'age' => 10,
            'qualification' => 5,
        ], Setting::matchWeights());
    }

    public function test_write_updates_existing_key_instead_of_duplicating(): void
    {
        Setting::write('greeting', 'hello');
        Setting::write('greeting', 'namaste');

        $this->assertSame(1, Setting::query()->count());
        $this->assertSame('namaste', Setting::read('greeting'));
    }

    public function test_forget_removes_override_so_read_falls_back_to_default(): void
    {
        Setting::write('greeting', 'hello');

        Setting::forget('greeting');

        $this->assertSame('fallback', Setting::read('greeting', 'fallback'));
    }

    public function test_write_match_weights_saves_known_keys_as_integers(): void
    {
        Setting::writeMatchWeights([
            'purpose' => '20',
            'interests' => 30,
            'language' => 20,
            'dzongkhag' => 10,
            'age' => 10,
            'qualification' => 10,
            'bogus' => 50,
        ]);

        $expected = [
            'purpose' => 20,
            'interests' => 30,
            'language' => 20,
            'dzongkhag' => 10,
            'age' => 10,
            'qualification' => 10,
        ];
        $stored = Setting::read(Setting::MATCH_WEIGHTS);
        ksort($expected);
        ksort($stored);

        // MySQL's JSON column does not keep key order, so compare key by key.
        $this->assertSame($expected, $stored);
    }

    public function test_write_match_weights_rejects_total_other_than_100_and_stores_nothing(): void
    {
        try {
            Setting::writeMatchWeights([...config('matching.weights'), 'purpose' => 50]);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['weights' => ['Weights must add up to 100 (currently 120).']],
                $exception->errors(),
            );
        }

        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }

    public function test_write_match_weights_rejects_out_of_range_weights_even_when_total_is_100(): void
    {
        try {
            Setting::writeMatchWeights([
                'purpose' => 130,
                'interests' => -30,
                'language' => 0,
                'dzongkhag' => 0,
                'age' => 0,
                'qualification' => 0,
            ]);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame(['purpose', 'interests'], array_keys($exception->errors()));
        }

        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }

    public function test_write_match_weights_rejects_fractional_weight_even_when_truncated_total_is_100(): void
    {
        try {
            Setting::writeMatchWeights([...config('matching.weights'), 'purpose' => '12.9', 'interests' => 43]);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame(['purpose'], array_keys($exception->errors()));
        }

        $this->assertNull(Setting::read(Setting::MATCH_WEIGHTS));
    }

    public function test_total_of_sums_numeric_weights_and_ignores_blanks(): void
    {
        $this->assertSame(45, Setting::totalOf(['purpose' => 30, 'interests' => '15', 'language' => null, 'age' => '']));
    }
}
