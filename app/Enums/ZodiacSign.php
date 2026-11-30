<?php

namespace App\Enums;

use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;

enum ZodiacSign: string implements HasLabel
{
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

    public function getLabel(): string
    {
        return $this->name;
    }

    /**
     * Work out the western zodiac sign for a date of birth.
     */
    public static function fromBirthday(CarbonInterface $birthday): self
    {
        $monthDay = (int) $birthday->format('md');

        return match (true) {
            $monthDay >= 321 && $monthDay <= 419 => self::Aries,
            $monthDay >= 420 && $monthDay <= 520 => self::Taurus,
            $monthDay >= 521 && $monthDay <= 620 => self::Gemini,
            $monthDay >= 621 && $monthDay <= 722 => self::Cancer,
            $monthDay >= 723 && $monthDay <= 822 => self::Leo,
            $monthDay >= 823 && $monthDay <= 922 => self::Virgo,
            $monthDay >= 923 && $monthDay <= 1022 => self::Libra,
            $monthDay >= 1023 && $monthDay <= 1121 => self::Scorpio,
            $monthDay >= 1122 && $monthDay <= 1221 => self::Sagittarius,
            $monthDay >= 120 && $monthDay <= 218 => self::Aquarius,
            $monthDay >= 219 && $monthDay <= 320 => self::Pisces,
            default => self::Capricorn,
        };
    }
}
