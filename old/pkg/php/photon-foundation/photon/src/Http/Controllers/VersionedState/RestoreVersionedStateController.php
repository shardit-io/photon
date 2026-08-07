<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\UpdateDocumentMetadata;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;

final class RestoreVersionedStateController extends Controller
{
    public function __invoke(
        Request $request,
        VersionedStateStudioPayloads $payloads,
        CommandBus $commands,
    ): JsonResponse {
        $validated = $request->validate([
            'aggregateType' => ['nullable', 'string'],
            'aggregateId' => ['nullable', 'string'],
            'documentKey' => ['nullable', 'string'],
            'pageKey' => ['nullable', 'string'],
            'revisionId' => ['required', 'string'],
            'expectedAggregateVersion' => ['nullable', 'integer', 'min:0'],
        ]);

        $aggregate = $payloads->resolveAggregate($validated);

        if ($aggregate['aggregateType'] !== Document::TYPE) {
            return response()->json([
                'ok' => false,
                'code' => 'versioned_state_restore_unsupported',
                'message' => 'Generic restore supports Photon document metadata only. Domain packages must own restore for other aggregates.',
                'aggregateType' => $aggregate['aggregateType'],
                'aggregateId' => $aggregate['aggregateId'],
            ], 422);
        }

        $row = DB::table(EventStore::TABLE)
            ->where('event_id', (string) $validated['revisionId'])
            ->where('aggregate_type', $aggregate['aggregateType'])
            ->where('aggregate_id', $aggregate['aggregateId'])
            ->first();
        abort_if($row === null, 404, 'Revision was not found for this aggregate.');

        $eventPayload = $payloads->decodeJson($row->payload ?? null);
        $documentPayload = $eventPayload['documentPayload'] ?? null;

        if (! is_array($documentPayload)) {
            return response()->json([
                'ok' => false,
                'code' => 'versioned_state_restore_unavailable',
                'message' => 'The selected revision does not contain Photon document metadata.',
            ], 422);
        }

        $expectedVersion = isset($validated['expectedAggregateVersion'])
            ? (int) $validated['expectedAggregateVersion']
            : $payloads->currentVersion($aggregate);

        try {
            $commands->dispatch(new UpdateDocumentMetadata(
                documentId: $aggregate['aggregateId'],
                expectedAggregateVersion: $expectedVersion,
                documentPayload: $documentPayload,
            ));
        } catch (ConcurrencyException $exception) {
            return response()->json([
                'ok' => false,
                'conflict' => [
                    'kind' => 'concurrency',
                    'message' => $exception->getMessage(),
                    'aggregateType' => $exception->aggregateType,
                    'aggregateId' => $exception->aggregateId,
                    'expectedAggregateVersion' => $exception->expectedVersion,
                    'actualAggregateVersion' => $exception->actualVersion,
                ],
            ], 409);
        }

        return response()->json($payloads->commandResult(
            $aggregate,
            app(CausationContext::class)->lastRecordedEventId(),
        ));
    }
}
