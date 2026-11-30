<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Gender: string implements HasLabel
{
    case Man = 'man';
    case Woman = 'woman';
    case Nonbinary = 'nonbinary';

    public function getLabel(): string
    {
        return $this->name;
    }

    /**
     * The column on the users table that records interest in this gender.
     */
    public function interestColumn(): string
    {
        return match ($this) {
            self::Man => 'interested_in_men',
            self::Woman => 'interested_in_women',
            self::Nonbinary => 'interested_in_nonbinary',
        };
    }
}
