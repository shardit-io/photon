<?php

namespace Init\Parties\Ext;

class PartyContactFilamentExtRegistry
{
    protected static array $registered = [
        'form_components' => [],
    ];

    public static function registerFormComponent(mixed $component): void
    {
        self::$registered['form_components'][] = $component;
    }

    public static function getFormComponents(): array
    {
        return self::$registered['form_components'];
    }
}
