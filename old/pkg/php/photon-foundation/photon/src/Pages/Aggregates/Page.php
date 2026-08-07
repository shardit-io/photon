<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Aggregates;

use Init\Photon\VersionedState\Aggregate;

abstract class Page extends Aggregate
{
    public static function reconstitute(iterable $events): static
    {
        $aggregate = new static;

        foreach ($events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }
}
