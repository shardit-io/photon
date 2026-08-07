<?php

namespace Init\Parties\Enums;

use Filament\Support\Contracts\HasLabel;

enum PartyIdentifierEnum: string
{
    case BIN = 'bin';
    case IIN = 'iin';
    case VAT_REGISTRATION_NUMBER = 'vat_registration_number';
    case REGISTRATION_NUMBER = 'registration_number';
    case PASSPORT = 'passport';
    case EXTERNAL_ID = 'external_id';

    public function getLabel(): string
    {
        return match ($this) {
            self::BIN => 'БИН',
            self::IIN => 'ИИН',
            self::VAT_REGISTRATION_NUMBER => 'Номер налоговой регистрации',
            self::REGISTRATION_NUMBER => 'Номер регистрации',
            self::PASSPORT => 'Паспорт',
            self::EXTERNAL_ID => 'Внешний ID',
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
