<?php

namespace Tests\Feature\Models;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
