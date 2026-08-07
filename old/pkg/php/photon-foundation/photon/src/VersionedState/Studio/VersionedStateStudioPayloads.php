<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Studio;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Inspection\InspectableAggregateState;
use Init\Photon\VersionedState\Releases\ReleaseContentsProjection;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Init\Photon\VersionedState\Releases\StaleDraftResolution;

final class VersionedStateStudioPayloads
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{aggregateType:string,aggregateId:string,pageKey:?string,documentKey:?string}
     */
    public function resolveAggregate(array $input): array
    {
        $aggregateType = $this->stringOrNull($input['aggregateType'] ?? null);
        $aggregateId = $this->stringOrNull($input['aggregateId'] ?? null);
        $pageKey = $this->stringOrNull($input['pageKey'] ?? null);
        $documentKey = $this->stringOrNull($input['documentKey'] ?? null);

        if ($aggregateType === Document::TYPE && $aggregateId !== null && ! Str::isUuid($aggregateId)) {
            $view = $this->resolveDocumentView(
                $documentKey,
                $pageKey,
                $aggregateId,
            );

            if ($view instanceof DocumentView) {
                return $this->documentAggregate($view, $pageKey);
            }

            abort(422, 'Photon document history requires an event-sourced document aggregate id or resolvable pageKey.');
        }

        if ($aggregateType !== null && $aggregateId !== null) {
            return [
                'aggregateType' => $aggregateType,
                'aggregateId' => $aggregateId,
                'pageKey' => $pageKey,
                'documentKey' => $documentKey,
            ];
        }

        $view = $this->resolveDocumentView($documentKey, $pageKey);

        if ($view instanceof DocumentView) {
            return $this->documentAggregate($view, $pageKey);
        }

        abort(422, 'aggregateType and aggregateId are required for this versioned-state request.');
    }

    private function resolveDocumentView(?string $documentKey, ?string $pageKey, ?string $fallbackPageKey = null): ?DocumentView
    {
        if ($documentKey !== null && Str::isUuid($documentKey)) {
            $view = DocumentView::query()->find($documentKey);

            if ($view instanceof DocumentView) {
                return $view;
            }
        }

        foreach ([$pageKey, $documentKey, $fallbackPageKey] as $candidate) {
            if ($candidate === null || trim($candidate) === '') {
                continue;
            }

            $view = DocumentView::query()->where('page_key', $candidate)->first();

            if ($view instanceof DocumentView) {
                return $view;
            }
        }

        return null;
    }

    /**
     * @return array{aggregateType:string,aggregateId:string,pageKey:?string,documentKey:?string}
     */
    private function documentAggregate(DocumentView $view, ?string $pageKey): array
    {
        return [
            'aggregateType' => Document::TYPE,
            'aggregateId' => (string) $view->id,
            'pageKey' => is_string($view->page_key ?? null) ? (string) $view->page_key : $pageKey,
            'documentKey' => (string) $view->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function historyEntry(object $row): array
    {
        $metadata = $this->decodeJson($row->metadata ?? null);
        $payload = $this->decodeJson($row->payload ?? null);
        $summary = [
            'appendOrder' => (int) ($row->append_order ?? 0),
            'schemaVersion' => (int) ($row->schema_version ?? 1),
            'state' => ($row->release_id ?? null) === null ? 'published' : 'release',
            'correlationId' => $row->correlation_id ?? null,
            'causationId' => $metadata['causation_id'] ?? null,
            'correctsEventId' => $metadata['corrects_event_id'] ?? null,
            'payloadKeys' => array_keys($payload),
        ];

        return [
            'id' => (string) $row->event_id,
            'aggregateType' => (string) $row->aggregate_type,
            'aggregateId' => (string) $row->aggregate_id,
            'aggregateVersion' => (int) $row->aggregate_version,
            'eventType' => (string) $row->event_type,
            'label' => $this->eventLabel((string) $row->event_type),
            'recordedAt' => $this->date($row->recorded_at ?? null),
            'actorLabel' => $this->actorLabel($metadata),
            'releaseId' => $this->stringOrNull($row->release_id ?? null),
            'operationId' => $this->stringOrNull($row->operation_id ?? null),
            'isLegacyImported' => (bool) ($metadata['legacy_import'] ?? $metadata['is_legacy'] ?? false),
            'isCorrection' => isset($metadata['corrects_event_id']),
            'isRestore' => str_contains(strtolower((string) $row->event_type), 'restored'),
            'summary' => $summary,
            'payload' => $payload,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function release(ReleaseView $release): array
    {
        $releaseId = (string) $release->getKey();

        return [
            'id' => $releaseId,
            'name' => (string) $release->getAttribute('name'),
            'status' => (string) $release->getAttribute('status'),
            'aggregateVersion' => (int) ($release->getAttribute('aggregate_version') ?? 0),
            'scheduledFor' => $this->date($release->getAttribute('scheduled_for')),
            'publishedAt' => $this->date($release->getAttribute('published_at')),
            'contentsCount' => ReleaseContentsProjection::query()->where('release_id', $releaseId)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function releaseContent(ReleaseContentsProjection $content): array
    {
        $summary = $content->getAttribute('summary');

        return [
            'releaseId' => (string) $content->getAttribute('release_id'),
            'aggregateType' => (string) $content->getAttribute('aggregate_type'),
            'aggregateId' => (string) $content->getAttribute('aggregate_id'),
            'summary' => is_array($summary) ? $summary : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function operation(object $operation): array
    {
        $progress = is_array($operation->progress ?? null) ? $operation->progress : [];
        $progressDetail = is_array($operation->progress_detail ?? null) ? $operation->progress_detail : [];
        $parameters = is_array($operation->parameters ?? null) ? $operation->parameters : [];
        $reversibility = $operation->reversibility ?? null;
        $reversibilityValue = $reversibility instanceof \BackedEnum
            ? (string) $reversibility->value
            : (is_string($reversibility) ? $reversibility : null);

        return [
            'id' => (string) $operation->id,
            'kind' => (string) $operation->kind,
            'status' => (string) $operation->status,
            'label' => $parameters['label'] ?? $this->eventLabel((string) $operation->kind),
            'startedAt' => $this->date($operation->started_at ?? null),
            'updatedAt' => $this->date($operation->updated_at ?? $operation->completed_at ?? null),
            'progress' => [
                ...$progress,
                ...($progressDetail !== [] ? ['detail' => $progressDetail] : []),
            ],
            'reversible' => $reversibilityValue !== 'irreversible',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function staleDraft(StaleDraftResolution $resolution): ?array
    {
        if ($resolution->mode === StaleDraftResolution::MODE_IGNORED) {
            return null;
        }

        return [
            'mode' => $resolution->mode,
            'aggregateType' => $resolution->aggregateType,
            'aggregateId' => $resolution->aggregateId,
            'releaseId' => $resolution->releaseId,
            'draftChangedPaths' => $resolution->draftChangedPaths,
            'releasedChangedPaths' => $resolution->releasedChangedPaths,
            'strictMode' => $resolution->strictMode,
            'surface' => $resolution->surface === null
                ? null
                : [
                    'base' => $resolution->surface->base,
                    'current' => $resolution->surface->current,
                    'draft' => $resolution->surface->draft,
                ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function aggregateState(object $aggregate): array
    {
        if ($aggregate instanceof InspectableAggregateState) {
            return $aggregate->toInspectionState();
        }

        return [
            'class' => $aggregate::class,
        ];
    }

    /**
     * @param  array<string, mixed>  $aggregate
     */
    public function currentVersion(array $aggregate): int
    {
        $value = DB::table(EventStore::TABLE)
            ->where('aggregate_type', $aggregate['aggregateType'])
            ->where('aggregate_id', $aggregate['aggregateId'])
            ->whereNull('release_id')
            ->orderByDesc('aggregate_version')
            ->orderByDesc('append_order')
            ->value('aggregate_version');

        return is_numeric($value) ? max(0, (int) $value) : 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function commandResult(array $aggregate, ?string $lastRecordedEventId = null): array
    {
        return [
            'ok' => true,
            'aggregateType' => $aggregate['aggregateType'],
            'aggregateId' => $aggregate['aggregateId'],
            'aggregateVersion' => $this->currentVersion($aggregate),
            'lastRecordedEventId' => $lastRecordedEventId,
        ];
    }

    private function eventLabel(string $eventType): string
    {
        $short = class_basename($eventType);
        $words = preg_replace('/(?<!^)[A-Z]/', ' $0', $short);

        return trim((string) $words) ?: $short;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function actorLabel(array $metadata): ?string
    {
        $actor = $metadata['actor'] ?? null;

        if (is_string($actor) && trim($actor) !== '') {
            return $actor;
        }

        if (is_array($actor)) {
            foreach (['email', 'name', 'id'] as $key) {
                if (is_string($actor[$key] ?? null) && trim((string) $actor[$key]) !== '') {
                    return (string) $actor[$key];
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    public function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
