<?php

namespace App\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A key/value pair staff can change without a deploy.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    public const MATCH_WEIGHTS = 'match_weights';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    public static function read(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        return $setting === null ? $default : $setting->value;
    }

    public static function write(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function forget(string $key): void
    {
        static::query()->where('key', $key)->delete();
    }

    /**
     * Match score weights: config defaults overlaid with the staff override.
     *
     * @return array<string, int>
     */
    public static function matchWeights(): array
    {
        $defaults = config('matching.weights');
        $stored = static::read(self::MATCH_WEIGHTS, []);
        $merged = array_merge($defaults, array_intersect_key((array) $stored, $defaults));

        return array_map('intval', $merged);
    }
}
