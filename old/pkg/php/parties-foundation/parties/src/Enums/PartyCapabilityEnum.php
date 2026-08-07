<?php

namespace Init\Parties\Enums;

use Filament\Support\Contracts\HasLabel;

enum PartyCapabilityEnum: string
{
    case COUNTERPARTY = 'counterparty';
    case CUSTOMER = 'customer';
    case SUPPLIER = 'supplier';
    case EMPLOYEE = 'employee';
    case CONTACT_PERSON = 'contact_person';

    public function getLabel(): string
    {
        return match ($this) {
            self::COUNTERPARTY => 'Контрагент',
            self::CUSTOMER => 'Клиент',
            self::SUPPLIER => 'Поставщик',
            self::EMPLOYEE => 'Сотрудник',
            self::CONTACT_PERSON => 'Контактное лицо',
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
