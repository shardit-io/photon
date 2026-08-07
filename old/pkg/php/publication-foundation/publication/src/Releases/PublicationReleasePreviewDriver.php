<?php

declare(strict_types=1);

namespace Init\Publication\Releases;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\Releases\ReleasePreviewDriver;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationPayload;

final class PublicationReleasePreviewDriver implements ReleasePreviewDriver
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
    ) {}

    public function apply(Event $event, ProjectorDispatchContext $context): void
    {
        $this->syncPreviewForRelease(
            $context->releaseId ?? '',
            $context->aggregateType,
            $context->aggregateId,
            CarbonImmutable::instance($context->recordedAt),
        );
    }

    public function cleanup(string $releaseId, string $aggregateId): void
    {
        $publication = Publication::query()
            ->withReleasePlaceholders()
            ->find($aggregateId);

        if ($publication === null) {
            return;
        }

        $releasePayload = is_array($publication->release_payload) ? $publication->release_payload : null;

        if (($releasePayload['release_id'] ?? null) !== $releaseId) {
            return;
        }

        $survivingReleaseId = DB::table('release_contents')
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $aggregateId)
            ->where('release_id', '!=', $releaseId)
            ->orderByDesc('updated_at')
            ->orderByDesc('release_id')
            ->value('release_id');

        if (is_string($survivingReleaseId) && $survivingReleaseId !== '') {
            $survivingTimestamp = DB::table('release_contents')
                ->where('release_id', $survivingReleaseId)
                ->where('aggregate_type', PublicationAggregate::TYPE)
                ->where('aggregate_id', $aggregateId)
                ->value('updated_at');

            $this->syncPreviewForRelease(
                $survivingReleaseId,
                PublicationAggregate::TYPE,
                $aggregateId,
                $this->normalizeTimestamp($survivingTimestamp),
            );

            return;
        }

        if ($this->isPreviewOnlyProjection($publication)) {
            DB::table('publications')->where('id', $aggregateId)->delete();

            return;
        }

        DB::table('publications')
            ->where('id', $aggregateId)
            ->update([
                'release_payload' => null,
                'release_aggregate_version' => null,
            ]);
    }

    private function syncPreviewForRelease(
        string $releaseId,
        string $aggregateType,
        string $aggregateId,
        ?CarbonImmutable $recordedAt,
    ): void {
        $releaseEvents = iterator_to_array(
            $this->events->loadReleaseStream(
                $releaseId,
                PublicationAggregate::TYPE,
                $aggregateId,
            ),
            false,
        );

        $aggregate = $this->aggregates->load($aggregateId);

        foreach ($releaseEvents as $releaseEvent) {
            $aggregate->apply($releaseEvent);
        }

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot cache release preview for missing publication aggregate [%s] in release [%s].',
                $aggregateId,
                $releaseId,
            ));
        }

        $timestamp = ($recordedAt ?? now()->utc())->format('Y-m-d H:i:s.u');
        $previewPayload = $aggregate->draftPayload() ?? $aggregate->currentPayload();
        $previewAggregateVersion = $aggregate->version();
        $encodedPreviewPayload = $this->encodeJson([
            'release_id' => $releaseId,
            'payload' => $previewPayload,
        ]);

        $publication = Publication::query()
            ->withReleasePlaceholders()
            ->find($aggregateId);

        if ($publication === null) {
            DB::table('publications')->insert([
                'id' => $aggregateId,
                'entity_code' => $aggregate->entityCode(),
                'slug' => $this->previewOnlySlug($aggregateId),
                'title' => null,
                'content' => null,
                'current_payload' => null,
                'draft_payload' => null,
                'release_payload' => $encodedPreviewPayload,
                'current_aggregate_version' => 0,
                'draft_aggregate_version' => null,
                'release_aggregate_version' => $previewAggregateVersion,
                'draft_base_event_id' => null,
                'draft_stale_since' => null,
                'schema_version' => $aggregate->schemaVersion(),
                'meta' => $this->encodeJson($aggregate->meta()),
                'status' => PublicationStatus::DRAFT->value,
                'published_at' => null,
                'archived_at' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        } else {
            DB::table('publications')
                ->where('id', $aggregateId)
                ->update([
                    'entity_code' => $aggregate->entityCode(),
                    'release_payload' => $encodedPreviewPayload,
                    'release_aggregate_version' => $previewAggregateVersion,
                    'updated_at' => $timestamp,
                ]);
        }

        DB::table('release_contents')->updateOrInsert(
            [
                'release_id' => $releaseId,
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
            ],
            [
                'summary' => $this->encodeJson([
                    'title' => PublicationPayload::title($previewPayload),
                    'slug' => $aggregate->slug(),
                    'entity_code' => $aggregate->entityCode(),
                    'status' => $aggregate->status()->value,
                ]),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );
    }

    private function isPreviewOnlyProjection(Publication $publication): bool
    {
        return ! is_array($publication->current_payload)
            && ! is_array($publication->draft_payload);
    }

    private function previewOnlySlug(string $aggregateId): string
    {
        return '__release_preview__:'.$aggregateId;
    }

    private function normalizeTimestamp(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof CarbonImmutable) {
            return $value->utc();
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc();
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value, 'UTC')->utc();
    }

    private function encodeJson(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
