<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReportStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Actioned = 'actioned';
    case Dismissed = 'dismissed';

    public function getLabel(): string
    {
        return $this->name;
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Actioned => 'danger',
            self::Dismissed => 'gray',
        };
    }
}
