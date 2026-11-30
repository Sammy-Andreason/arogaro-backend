<?php

namespace App\Enums;

use App\Enums\Concerns\HasHeadlineLabel;
use Filament\Support\Contracts\HasLabel;

enum Gender: string implements HasLabel
{
    use HasHeadlineLabel;

    case Man = 'man';
    case Woman = 'woman';
    case Nonbinary = 'nonbinary';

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
