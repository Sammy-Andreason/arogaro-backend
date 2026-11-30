<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Purpose: string implements HasLabel
{
    case HereToDate = 'here_to_date';
    case OpenToChat = 'open_to_chat';
    case ReadyForRelationship = 'ready_for_relationship';

    public function getLabel(): string
    {
        return match ($this) {
            self::HereToDate => 'Here to date',
            self::OpenToChat => 'Open to chat',
            self::ReadyForRelationship => 'Ready for relationship',
        };
    }
}
