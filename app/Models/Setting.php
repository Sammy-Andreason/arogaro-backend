<?php

namespace App\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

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
        return static::query()->where('key', $key)->first()?->value ?? $default;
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
        $stored = Arr::only((array) static::read(self::MATCH_WEIGHTS, []), array_keys($defaults));

        return array_map('intval', [...$defaults, ...$stored]);
    }
}
