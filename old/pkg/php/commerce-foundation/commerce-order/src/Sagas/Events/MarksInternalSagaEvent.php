<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Events;

use Init\Photon\VersionedState\EventMetadata;

trait MarksInternalSagaEvent
{
    private static function markInternal(?EventMetadata $metadata): EventMetadata
    {
        $metadata ??= new EventMetadata;

        if ($metadata->isInternal) {
            return $metadata;
        }

        return EventMetadata::fromArray(array_merge(
            $metadata->toArray(),
            ['is_internal' => true],
        ));
    }
}
