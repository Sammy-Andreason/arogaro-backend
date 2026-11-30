<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

enum Qualification: string implements HasLabel
{
    case Grade10 = 'grade_10';
    case Grade12 = 'grade_12';
    case Diploma = 'diploma';
    case Degree = 'degree';
    case Master = 'master';

    public function getLabel(): string
    {
        return match ($this) {
            self::Grade10 => '10 Grades',
            self::Grade12 => '12 Grades',
            default => Str::headline($this->name),
        };
    }

    /**
     * Ordinal level used to measure how far apart two qualifications are.
     */
    public function level(): int
    {
        return match ($this) {
            self::Grade10 => 1,
            self::Grade12 => 2,
            self::Diploma => 3,
            self::Degree => 4,
            self::Master => 5,
        };
    }
}
