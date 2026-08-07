<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;

it('registers an explicit publication detail barrier for read-your-writes flows', function (): void {
    /** @var ReadBarrierRegistry $registry */
    $registry = app(ReadBarrierRegistry::class);
    $barrier = $registry->for(PublicationResource::readYourWritesSurface());

    expect($barrier)->toBeInstanceOf(AggregateStateReadBarrier::class);
});
