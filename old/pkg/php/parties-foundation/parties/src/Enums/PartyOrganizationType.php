<?php

namespace Init\Parties\Enums;

enum PartyOrganizationType: string
{
    case LLP = 'llp';
    case JSC = 'jsc';
    case SOLE_PROPRIETOR = 'sole_proprietor';
    case NON_PROFIT = 'non_profit';
    case GOVERNMENT = 'government';
    case OTHER = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::LLP => 'ТОО',
            self::JSC => 'АО',
            self::SOLE_PROPRIETOR => 'ИП',
            self::NON_PROFIT => 'НКО',
            self::GOVERNMENT => 'Гос. структура',
            self::OTHER => 'Другое',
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
