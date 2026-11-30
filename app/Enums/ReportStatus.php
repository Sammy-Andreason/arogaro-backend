<?php

namespace App\Enums;

use App\Enums\Concerns\HasHeadlineLabel;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReportStatus: string implements HasColor, HasLabel
{
    use HasHeadlineLabel;

    case Open = 'open';
    case Actioned = 'actioned';
    case Dismissed = 'dismissed';

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Actioned => 'danger',
            self::Dismissed => 'gray',
        };
    }
}
