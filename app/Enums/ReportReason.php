<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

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
            self::FakeProfile => 'Fake profile',
            self::InappropriatePhotos => 'Inappropriate photos',
            self::Scam => 'Scam or spam',
            default => $this->name,
        };
    }
}
