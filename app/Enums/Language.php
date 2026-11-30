<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Language: string implements HasLabel
{
    case English = 'english';
    case Dzongkha = 'dzongkha';
    case Nepali = 'nepali';
    case Hindi = 'hindi';
    case Sharchop = 'sharchop';
    case Khengkha = 'khengkha';
    case Japanese = 'japanese';
    case Korean = 'korean';
    case Others = 'others';

    public function getLabel(): string
    {
        return $this->name;
    }
}
