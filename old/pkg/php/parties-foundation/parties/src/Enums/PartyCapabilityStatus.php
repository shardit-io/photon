<?php

namespace Init\Parties\Enums;

use Filament\Support\Contracts\HasLabel;

enum PartyCapabilityStatus: string
{
    case ENABLED = 'enabled';
    case DISABLED = 'disabled';

    public function getLabel(): string
    {
        return match ($this) {
            self::ENABLED => 'Включено',
            self::DISABLED => 'Отключено',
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
