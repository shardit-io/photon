<?php

namespace Init\Parties\Enums;

use Filament\Support\Colors\Color;

enum PartyType: string
{
    case PERSON = 'person';
    case ORGANIZATION = 'organization';

    public function getLabel(): string
    {
        return match ($this) {
            self::PERSON => 'Физическое лицо',
            self::ORGANIZATION => 'Организация',
        };
    }

    public function getColor()
    {
        return match ($this) {
            self::ORGANIZATION => Color::Cyan,
            self::PERSON => Color::Mist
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
