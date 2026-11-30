<?php

namespace App\Enums;

use App\Enums\Concerns\HasHeadlineLabel;
use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;

enum ZodiacSign: string implements HasLabel
{
    use HasHeadlineLabel;

    case Aries = 'aries';
    case Taurus = 'taurus';
    case Gemini = 'gemini';
    case Cancer = 'cancer';
    case Leo = 'leo';
    case Virgo = 'virgo';
    case Libra = 'libra';
    case Scorpio = 'scorpio';
    case Sagittarius = 'sagittarius';
    case Capricorn = 'capricorn';
    case Aquarius = 'aquarius';
    case Pisces = 'pisces';

    /**
     * Work out the western zodiac sign for a date of birth.
     */
    public static function fromBirthday(CarbonInterface $birthday): self
    {
        $monthDay = (int) $birthday->format('md');

        return match (true) {
            $monthDay >= 1222 || $monthDay < 120 => self::Capricorn,
            $monthDay >= 1122 => self::Sagittarius,
            $monthDay >= 1023 => self::Scorpio,
            $monthDay >= 923 => self::Libra,
            $monthDay >= 823 => self::Virgo,
            $monthDay >= 723 => self::Leo,
            $monthDay >= 621 => self::Cancer,
            $monthDay >= 521 => self::Gemini,
            $monthDay >= 420 => self::Taurus,
            $monthDay >= 321 => self::Aries,
            $monthDay >= 219 => self::Pisces,
            default => self::Aquarius,
        };
    }
}
