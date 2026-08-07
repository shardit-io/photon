<?php

namespace Init\Parties\Ext;

use Filament\Actions\Action;

class PartyFilamentExtRegistry
{
    protected static array $registered = [
        'form_components' => [],
        'form_actions' => [],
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
