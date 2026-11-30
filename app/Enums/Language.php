<?php

namespace App\Enums;

use App\Enums\Concerns\HasHeadlineLabel;
use Filament\Support\Contracts\HasLabel;

enum Language: string implements HasLabel
{
    use HasHeadlineLabel;

    case English = 'english';
    case Dzongkha = 'dzongkha';
    case Nepali = 'nepali';
    case Hindi = 'hindi';
    case Sharchop = 'sharchop';
    case Khengkha = 'khengkha';
    case Japanese = 'japanese';
    case Korean = 'korean';
    case Others = 'others';
}
