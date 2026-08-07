<?php

namespace Tests\Support;

use Filament\Support\Components\Component;
use Filament\Support\Components\ComponentManager;
use ReflectionClass;
use ReflectionMethod;

class TestingFilamentComponentManager extends ComponentManager
{
    /**
     * Avoid retaining method metadata for every dynamic component class across the full suite.
     *
     * @return array<string, \Closure>
     */
    public function extractPublicMethods(Component $component): array
    {
        $values = [];

        foreach ((new ReflectionClass($component))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $values[$method->getName()] = $component->{$method->getName()}(...);
        }

        return $values;
    }
}
