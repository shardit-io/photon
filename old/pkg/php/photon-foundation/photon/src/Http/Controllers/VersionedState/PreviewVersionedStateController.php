<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Releases\ReleaseContentsProjection;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;
use Init\Photon\VersionedState\TimeTravel\AggregateReconstitutor;

final class PreviewVersionedStateController extends Controller
{
    public function __invoke(
        Request $request,
        VersionedStateStudioPayloads $payloads,
        AggregateReconstitutor $reconstitutor,
        ReleaseMutationGuard $guard,
        DraftAwareProjectionRegistry $registry,
    ): JsonResponse {
        $validated = $request->validate([
            'aggregateType' => ['nullable', 'string'],
            'aggregateId' => ['nullable', 'string'],
            'documentKey' => ['nullable', 'string'],
            'pageKey' => ['nullable', 'string'],
            'lens' => ['required', 'in:revision,release,time'],
            'revisionId' => ['nullable', 'string'],
            'releaseId' => ['nullable', 'string'],
            'timestamp' => ['nullable', 'string'],
        ]);

        $aggregate = $payloads->resolveAggregate($validated);
        $lens = (string) $validated['lens'];
        $historyEntry = null;

        if ($lens === 'release') {
            $guard->authorize();

            $releaseId = isset($validated['releaseId']) ? (string) $validated['releaseId'] : null;
            abort_if($releaseId === null || $releaseId === '', 422, 'releaseId is required for release preview.');

            $events = DB::table(EventStore::TABLE)
                ->where('aggregate_type', $aggregate['aggregateType'])
                ->where('aggregate_id', $aggregate['aggregateId'])
                ->where('release_id', $releaseId)
                ->orderBy('append_order')
                ->get()
                ->map(static fn (object $row): array => $payloads->historyEntry($row))
                ->values()
                ->all();
            $content = ReleaseContentsProjection::query()
                ->where('release_id', $releaseId)
                ->where('aggregate_type', $aggregate['aggregateType'])
                ->where('aggregate_id', $aggregate['aggregateId'])
                ->first();
            $state = [
                'releaseId' => $releaseId,
                'content' => $content instanceof ReleaseContentsProjection
                    ? $payloads->releaseContent($content)
                    : null,
                'events' => $events,
            ];
            $current = $reconstitutor->reconstituteCurrent(
                $aggregate['aggregateType'],
                $aggregate['aggregateId'],
            );

            return response()->json([
                'lens' => 'release',
                'readonly' => true,
                'aggregateType' => $aggregate['aggregateType'],
                'aggregateId' => $aggregate['aggregateId'],
                'state' => $state,
                'baseState' => $state,
                // The full materialized staged payload (registry-driven, generic) so
                // a client can diff the release against the live state — the wrapper
                // `state` above only carries the summary + events, not the payload.
                'releasePayload' => $this->materializedReleasePayload(
                    $aggregate['aggregateType'],
                    $aggregate['aggregateId'],
                    $releaseId,
                    $registry,
                ),
                'currentState' => $current === null
                    ? null
                    : [
                        ...$payloads->aggregateState($current->aggregate),
                        'maxAggregateVersion' => $current->maxAggregateVersion,
                    ],
                'historyEntry' => null,
            ]);
        }

        if ($lens === 'revision') {
            $revisionId = isset($validated['revisionId']) ? (string) $validated['revisionId'] : null;
            abort_if($revisionId === null || $revisionId === '', 422, 'revisionId is required for revision preview.');

            $row = DB::table(EventStore::TABLE)
                ->where('event_id', $revisionId)
                ->where('aggregate_type', $aggregate['aggregateType'])
                ->where('aggregate_id', $aggregate['aggregateId'])
                ->first();
            abort_if($row === null, 404, 'Revision was not found for this aggregate.');

            $historyEntry = $payloads->historyEntry($row);
            $timestamp = $this->date((string) ($row->effective_at ?? $row->recorded_at));
        } else {
            $timestamp = $this->date((string) ($validated['timestamp'] ?? ''));
        }

        $reconstitution = $reconstitutor->reconstituteAsOf(
            $aggregate['aggregateType'],
            $aggregate['aggregateId'],
            $timestamp,
        );
        abort_if($reconstitution === null, 404, 'Aggregate state was not found for this lens.');
        $state = [
            ...$payloads->aggregateState($reconstitution->aggregate),
            'maxAggregateVersion' => $reconstitution->maxAggregateVersion,
        ];
        $current = $reconstitutor->reconstituteCurrent(
            $aggregate['aggregateType'],
            $aggregate['aggregateId'],
        );

        return response()->json([
            'lens' => $lens,
            'readonly' => true,
            'aggregateType' => $aggregate['aggregateType'],
            'aggregateId' => $aggregate['aggregateId'],
            'state' => $state,
            'baseState' => $state,
            'currentState' => $current === null
                ? null
                : [
                    ...$payloads->aggregateState($current->aggregate),
                    'maxAggregateVersion' => $current->maxAggregateVersion,
                ],
            'historyEntry' => $historyEntry,
        ]);
    }

    /**
     * Read the materialized staged payload for an aggregate from its release-preview
     * projection column (generic, via the registry: the ReleasePreviewDefinition
     * names the payloadColumn and the DraftAwareProjectionRegistration the table).
     * The column holds {release_id, payload}; only this release's cached preview is
     * returned (a different/absent release preview yields null).
     *
     * NOTE: this assumes the type stores its preview as {release_id, payload} in
     * registration.table.payloadColumn (true for document/publication/product). A
     * type that stores its preview OUT-OF-BAND (e.g. Profile, in
     * photon_profile_release_previews with a tree shape) returns null here and the
     * studio shows an "unavailable" notice rather than a misleading diff.
     */
    private function materializedReleasePayload(
        string $aggregateType,
        string $aggregateId,
        string $releaseId,
        DraftAwareProjectionRegistry $registry,
    ): mixed {
        $registration = $registry->for($aggregateType);
        $previewDefinition = $registry->releasePreviewFor($aggregateType);

        if ($registration === null || $previewDefinition === null) {
            return null;
        }

        $row = DB::table($registration->table)
            ->where($registration->primaryKey, $aggregateId)
            ->first();

        if ($row === null) {
            return null;
        }

        $raw = $row->{$previewDefinition->payloadColumn} ?? null;
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);

        if (! is_array($decoded) || ($decoded['release_id'] ?? null) !== $releaseId) {
            return null;
        }

        return $decoded['payload'] ?? null;
    }

    private function date(string $value): DateTimeImmutable
    {
        $trimmed = trim($value);

        return $trimmed === ''
            ? new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : new DateTimeImmutable($trimmed, new DateTimeZone('UTC'));
    }
}
