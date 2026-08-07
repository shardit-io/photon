<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Repeater;

use Filament\Forms\Components\Repeater;
use Init\Photon\Filament\EventSourcedRelationManager;
use InvalidArgumentException;

final class RepeaterAdapter
{
    /**
     * Default mode: rows stay inside the parent aggregate payload and dehydrate
     * into the parent resource command.
     */
    public static function valueObjects(string $name): Repeater
    {
        return Repeater::make($name)
            ->extraAttributes([
                'data-photon-repeater-mode' => 'value-objects',
            ]);
    }

    /**
     * Escape hatch: the repeater is only a declarative marker for a nested
     * command path owned by a dedicated relation manager.
     *
     * @param  class-string<EventSourcedRelationManager>  $relationManager
     */
    public static function separateAggregates(string $name, string $relationManager): Repeater
    {
        if (! is_a($relationManager, EventSourcedRelationManager::class, true)) {
            throw new InvalidArgumentException(sprintf(
                'Separate aggregate repeaters must point to an [%s] implementation, [%s] given.',
                EventSourcedRelationManager::class,
                $relationManager,
            ));
        }

        return Repeater::make($name)
            ->disabled()
            ->dehydrated(false)
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->extraAttributes([
                'data-photon-repeater-mode' => 'separate-aggregates',
                'data-photon-relation-manager' => $relationManager,
            ]);
    }
}
