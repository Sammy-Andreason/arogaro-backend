<?php

namespace App\Enums;

use App\Enums\Concerns\HasHeadlineLabel;
use Filament\Support\Contracts\HasLabel;

enum SwipeAction: string implements HasLabel
{
    use HasHeadlineLabel;

    case Like = 'like';
    case Pass = 'pass';
}
