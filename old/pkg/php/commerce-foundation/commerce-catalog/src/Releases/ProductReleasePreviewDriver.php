<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Releases;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Support\ProductAggregateHydrator;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\Releases\ReleasePreviewDriver;

final class ProductReleasePreviewDriver implements ReleasePreviewDriver
{
    public function __construct(
        private readonly ProductAggregateHydrator $aggregates,
    ) {}

    public function apply(Event $event, ProjectorDispatchContext $context): void
    {
        if ($context->releaseId === null) {
            return;
        }

        $this->syncPreviewForRelease(
            $context->releaseId,
            $context->aggregateType,
            $context->aggregateId,
            CarbonImmutable::instance($context->recordedAt),
            $event::schemaVersion(),
        );
    }

    public function cleanup(string $releaseId, string $aggregateId): void
    {
        $record = $this->connection()->table('commerce_catalog_items')
            ->where('id', $aggregateId)
            ->first();

        if ($record === null) {
            return;
        }

        $releasePayload = $this->decodeJson($record->release_payload);

        if (($releasePayload['release_id'] ?? null) !== $releaseId) {
            return;
        }

        $survivingReleaseId = $this->connection()->table('release_contents')
            ->where('aggregate_type', Product::TYPE)
            ->where('aggregate_id', $aggregateId)
            ->where('release_id', '!=', $releaseId)
            ->orderByDesc('updated_at')
            ->orderByDesc('release_id')
            ->value('release_id');

        if (is_string($survivingReleaseId) && $survivingReleaseId !== '') {
            $survivingTimestamp = $this->connection()->table('release_contents')
                ->where('release_id', $survivingReleaseId)
                ->where('aggregate_type', Product::TYPE)
                ->where('aggregate_id', $aggregateId)
                ->value('updated_at');

            $this->syncPreviewForRelease(
                $survivingReleaseId,
                Product::TYPE,
                $aggregateId,
                $this->normalizeTimestamp($survivingTimestamp),
            );

            return;
        }

        if ($record->current_payload === null && $record->draft_payload === null) {
            $this->connection()->table('commerce_catalog_items')
                ->where('id', $aggregateId)
                ->delete();

            return;
        }

        $this->connection()->table('commerce_catalog_items')
            ->where('id', $aggregateId)
            ->update([
                'release_payload' => null,
                'release_aggregate_version' => null,
                'updated_at' => now()->utc()->format('Y-m-d H:i:s.u'),
            ]);
    }

    private function syncPreviewForRelease(
        string $releaseId,
        string $aggregateType,
        string $aggregateId,
        ?CarbonImmutable $recordedAt = null,
        int $schemaVersion = 1,
    ): void {
        $aggregate = $this->aggregates->loadForRelease($aggregateId, $releaseId);
        $payload = $aggregate->draftPayload() ?? $aggregate->currentPayload();

        if (! is_array($payload)) {
            throw new \LogicException(sprintf(
                'Cannot cache release preview for missing catalog item [%s] in release [%s].',
                $aggregateId,
                $releaseId,
            ));
        }

        $payload = ProductPayload::normalize($payload);
        $record = $this->connection()->table('commerce_catalog_items')
            ->where('id', $aggregateId)
            ->first();
        $releasePayload = [
            'release_id' => $releaseId,
            'payload' => $payload,
        ];
        $timestamp = ($recordedAt ?? now()->utc())->format('Y-m-d H:i:s.u');

        if ($record === null) {
            $attributes = ProductPayload::projectionAttributes($payload);

            $this->connection()->table('commerce_catalog_items')->insert([
                'id' => $aggregateId,
                ...$attributes,
                'current_payload' => null,
                'draft_payload' => null,
                'meta' => $this->encodeJson($attributes['meta'] ?? []),
                'release_payload' => $this->encodeJson($releasePayload),
                'current_aggregate_version' => 0,
                'draft_aggregate_version' => null,
                'release_aggregate_version' => $aggregate->version(),
                'draft_base_event_id' => null,
                'draft_stale_since' => null,
                'schema_version' => $schemaVersion,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        } else {
            $this->connection()->table('commerce_catalog_items')
                ->where('id', $aggregateId)
                ->update([
                    'release_payload' => $this->encodeJson($releasePayload),
                    'release_aggregate_version' => $aggregate->version(),
                    'schema_version' => max((int) ($record->schema_version ?? 0), $schemaVersion),
                    'updated_at' => $timestamp,
                ]);
        }

        $this->connection()->table('release_contents')->updateOrInsert(
            [
                'release_id' => $releaseId,
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
            ],
            [
                'summary' => $this->encodeJson([
                    'name' => $payload['name'],
                    'slug' => $payload['slug'],
                    'status' => $payload['status'],
                ]),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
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

    private function connection(): ConnectionInterface
    {
        return DB::connection();
    }
}
