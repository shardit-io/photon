<?php

namespace Init\Parties\Listing\Ext;

class PartyListingFilamentExtRegistry
{
    protected static array $registered = [
        'form_components' => [],
        'relation_managers' => [],
    ];

    public static function registerFormComponent(mixed $component): void
    {
        self::$registered['form_components'][] = $component;
    }

    public static function getFormComponents(): array
    {
        return self::$registered['form_components'];
    }

    public static function registerRelationManager(string $relationManager): void
    {
        self::$registered['relation_managers'][] = $relationManager;
    }

    public static function getRelationManagers(): array
    {
        return self::$registered['relation_managers'];
    }
}
