<?php

namespace Init\Parties\Enums;

enum PartyPersonGender: string
{
    case MALE = 'male';
    case FEMALE = 'female';
    case NOT_SPECIFIED = 'not_specified';
    case OTHER = 'other';

    public function getLabel()
    {
        return match ($this) {
            self::MALE => 'Мужской',
            self::FEMALE => 'Женский',
            self::NOT_SPECIFIED => 'Не указан',
            self::OTHER => 'Другой',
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
