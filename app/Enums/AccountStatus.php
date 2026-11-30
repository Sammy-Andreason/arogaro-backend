<?php

namespace App\Enums;

use App\Enums\Concerns\HasHeadlineLabel;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum AccountStatus: string implements HasColor, HasIcon, HasLabel
{
    use HasHeadlineLabel;

    case Active = 'active';
    case Suspended = 'suspended';
    case Banned = 'banned';

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Suspended => 'warning',
            self::Banned => 'danger',
        };
    }

    /**
     * Shared by the badges and the staff moderation actions that move a member into this status. The Reactivate action
     * sets its own arrow icon, because the Active badge shows a check.
     */
    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Active => Heroicon::OutlinedCheckCircle,
            self::Suspended => Heroicon::OutlinedPauseCircle,
            self::Banned => Heroicon::OutlinedNoSymbol,
        };
    }

    /**
     * Confirmation text for a staff action that moves a member into this status.
     */
    public function moderationDescription(): string
    {
        return match ($this) {
            self::Active => 'The member can use the app and appears in discovery again.',
            self::Suspended => 'The member is hidden from other members and signed out of the app until reactivated.',
            self::Banned => 'The member is removed from discovery and cannot use the app.',
        };
    }

    /**
     * The reason a member in this status cannot sign in or use the API, or null when they can.
     */
    public function signInRefusal(): ?string
    {
        return match ($this) {
            self::Active => null,
            self::Suspended => 'This account is suspended.',
            self::Banned => 'This account has been banned.',
        };
    }
}
