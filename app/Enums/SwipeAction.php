<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SwipeAction: string implements HasLabel
{
    case Like = 'like';
    case Pass = 'pass';

    public function getLabel(): string
    {
        return $this->name;
    }
}
