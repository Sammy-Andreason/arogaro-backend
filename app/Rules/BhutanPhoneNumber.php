<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Translation\PotentiallyTranslatedString;

class BhutanPhoneNumber implements ValidationRule
{
    private const COUNTRY_CODE = '+975';

    /**
     * Convert typed input to E.164 (+975 and 8 digits), or null when it is not a Bhutan mobile number.
     */
    public static function normalize(mixed $input): ?string
    {
        if (! is_string($input) || $input === '') {
            return null;
        }

        $digits = Str::remove([' ', '-', '(', ')', '.'], $input);
        $digits = preg_replace('/^(?:\+975|00975|975)(?=\d{8}\z)/', '', $digits);

        $hasMobileShape = preg_match('/^\d{8}\z/', $digits) === 1
            && in_array(substr($digits, 0, 2), config('otp.mobile_prefixes'), true);

        return $hasMobileShape ? self::COUNTRY_CODE.$digits : null;
    }

    /**
     * Requests normalize the value first, so only a string already in normalized form passes.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || self::normalize($value) !== $value) {
            $fail('Enter a valid Bhutan mobile number.');
        }
    }
}
