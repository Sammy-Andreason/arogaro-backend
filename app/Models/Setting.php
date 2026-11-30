<?php

namespace App\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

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

    /**
     * Store a staff override of the match score weights.
     *
     * Unknown keys are dropped and missing keys fall back to the config default, so the rules are checked on the
     * weights that would actually be in force: each weight is a whole number from 0 to 100 (an integer string such as
     * "20" is fine), and together they add up to 100. Errors are keyed by weight name, or `weights` for the total, so
     * callers can map them onto their own fields.
     *
     * @param  array<string, mixed>  $weights
     *
     * @throws ValidationException when a weight is out of range or not whole, or the weights do not add up to 100.
     */
    public static function writeMatchWeights(array $weights): void
    {
        $defaults = config('matching.weights');
        $weights = [...$defaults, ...Arr::only($weights, array_keys($defaults))];

        $invalid = array_filter($weights, fn (mixed $weight): bool => filter_var($weight, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 100],
        ]) === false);

        if ($invalid !== []) {
            throw ValidationException::withMessages(array_map(
                fn (): string => 'Each weight must be a whole number from 0 to 100.',
                $invalid,
            ));
        }

        $weights = array_map('intval', $weights);
        $total = static::totalOf($weights);

        if ($total !== 100) {
            throw ValidationException::withMessages([
                'weights' => "Weights must add up to 100 (currently {$total}).",
            ]);
        }

        static::write(self::MATCH_WEIGHTS, $weights);
    }

    /**
     * Sum match weights, treating blank or non-numeric values as 0.
     *
     * @param  array<string, mixed>  $weights
     */
    public static function totalOf(array $weights): int
    {
        return array_sum(array_map(
            fn (mixed $weight): int => is_numeric($weight) ? (int) $weight : 0,
            $weights,
        ));
    }
}
