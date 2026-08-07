<?php

namespace Init\Parties\Membership\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum PartyUserMembershipStatus: string implements HasLabel, HasColor, HasIcon
{
    case ACTIVE = 'active';
    case INVITED = 'invited';
    case SUSPENDED = 'suspended';
    case REVOKED = 'revoked';

    public function getLabel(): string
    {
        return match ($this) {
            self::ACTIVE => 'Активен',
            self::INVITED => 'Приглашен',
            self::SUSPENDED => 'Приостановлен',
            self::REVOKED => 'Отозван',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::ACTIVE => 'success',
            self::INVITED => 'info',
            self::SUSPENDED => 'warning',
            self::REVOKED => 'danger',
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::ACTIVE => 'heroicon-m-check-badge',
            self::INVITED => 'heroicon-m-envelope',
            self::SUSPENDED => 'heroicon-m-pause-circle',
            self::REVOKED => 'heroicon-m-no-symbol',
        };
    }

    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }
}
