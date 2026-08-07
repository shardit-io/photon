<?php

namespace Init\Parties\Membership\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum PartyUserMembershipRole: string implements HasLabel, HasColor, HasIcon
{
    case OWNER = 'owner';
    case ADMIN = 'admin';
    case MEMBER = 'member';

    public function getLabel(): string
    {
        return match ($this) {
            self::OWNER => 'Владелец',
            self::ADMIN => 'Администратор',
            self::MEMBER => 'Участник',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::OWNER => 'success',
            self::ADMIN => 'info',
            self::MEMBER => 'gray',
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::OWNER => 'heroicon-m-key',
            self::ADMIN => 'heroicon-m-shield-check',
            self::MEMBER => 'heroicon-m-user',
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
