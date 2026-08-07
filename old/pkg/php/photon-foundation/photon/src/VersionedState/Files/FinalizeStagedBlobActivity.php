<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

use Illuminate\Support\Str;
use Init\Photon\VersionedState\Files\Events\FileFinalized;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class FinalizeStagedBlobActivity extends PhotonActivity
{
    public function __construct(
        private readonly BlobStorage $blobStorage,
    ) {}

    public function finalize(TwoPhaseUploadRequest $request): PermanentBlobReference
    {
        AssertNoSideEffectsDuringReplay::assert('Blob finalization must not run during replay.');

        if ($request->aggregateVersion === null) {
            throw new \InvalidArgumentException('Finalize flow requires a concrete aggregate version.');
        }

        $event = new FileFinalized(
            aggregateType: $request->aggregateType,
            aggregateId: $request->aggregateId,
            aggregateVersion: $request->aggregateVersion,
            field: $request->field,
            permanentBlob: $this->blobStorage->finalizeStagedBlob(
                reference: $request->stagedBlob,
                aggregateType: $request->aggregateType,
                aggregateId: $request->aggregateId,
                aggregateVersion: $request->aggregateVersion,
                field: $request->field,
                eventId: $request->targetEventId ?? (string) Str::uuid7(),
                targetKey: $request->targetKey,
            ),
        );

        $this->recordEvent(
            event: $event,
            aggregateType: $request->aggregateType,
            aggregateId: $request->aggregateId,
            expectedAggregateVersion: $request->aggregateVersion,
        );

        return $event->permanentBlob;
    }
}
