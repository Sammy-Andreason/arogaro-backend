<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

enum ReportReason: string implements HasLabel
{
    case FakeProfile = 'fake_profile';
    case InappropriatePhotos = 'inappropriate_photos';
    case Harassment = 'harassment';
    case Scam = 'scam';
    case Underage = 'underage';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scam => 'Scam or spam',
            default => Str::ucfirst(Str::lower(Str::headline($this->name))),
        };
    }
}
