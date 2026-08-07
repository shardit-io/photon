<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Releases;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\Releases\ReleasePreviewDriver;

/**
 * Materializes a page edit staged into a release onto the read model's
 * release_payload / release_aggregate_version columns + a release_contents row,
 * WITHOUT touching the live current_payload — mirrors
 * Init\Publication\Releases\PublicationReleasePreviewDriver for the page document.
 *
 * Registering it (via ReleasePreviewDefinition on the Document
 * DraftAwareProjectionRegistration) is what lets the release framework accept a
 * release-scoped Document event at all: ReleaseAwareProjector::on() throws
 * UnsupportedReleaseProjectionException for an aggregate type with no preview
 * driver. The publish side is DocumentReleasePublishDriver.
 *
 * SCOPE: only pages that ALREADY have a live projection row (the dominant case —
 * an existing published page edited inside a release). A page that first appears
 * inside a release (a "preview-only" row, which Publication synthesizes with a
 * placeholder slug) is deferred and guarded loud, because photon_document_views
 * has NOT NULL page_key + a UNIQUE route that a placeholder would have to satisfy.
 */
final class DocumentReleasePreviewDriver implements ReleasePreviewDriver
{
    public function __construct(
        private readonly DocumentAggregateHydrator $aggregates,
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
        $view = DocumentView::query()->find($aggregateId);

        if ($view === null) {
            return;
        }

        $releasePayload = is_array($view->release_payload) ? $view->release_payload : null;

        // Only the release that currently OWNS the cached preview clears it.
        if (($releasePayload['release_id'] ?? null) !== $releaseId) {
            return;
        }

        $survivingReleaseId = DB::table('release_contents')
            ->where('aggregate_type', DocumentAggregate::TYPE)
            ->where('aggregate_id', $aggregateId)
            ->where('release_id', '!=', $releaseId)
            ->orderByDesc('updated_at')
            ->orderByDesc('release_id')
            ->value('release_id');

        if (is_string($survivingReleaseId) && $survivingReleaseId !== '') {
            $survivingTimestamp = DB::table('release_contents')
                ->where('release_id', $survivingReleaseId)
                ->where('aggregate_type', DocumentAggregate::TYPE)
                ->where('aggregate_id', $aggregateId)
                ->value('updated_at');

            $this->syncPreviewForRelease(
                $survivingReleaseId,
                DocumentAggregate::TYPE,
                $aggregateId,
                $this->normalizeTimestamp($survivingTimestamp),
            );

            return;
        }

        // A release preview driver is the sanctioned writer of its own release_*
        // projection columns — it is invoked by the ReleaseAwareProjector (itself a
        // Projector) and mirrors ProfileReleasePreviewDriver. The directWrite rule
        // cannot see that indirection.
        // @phpstan-ignore-next-line photon.directWrite
        DB::table('photon_document_views')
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
        $aggregate = $this->aggregates->loadForRelease($aggregateId, $releaseId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot cache release preview for missing page document [%s] in release [%s].',
                $aggregateId,
                $releaseId,
            ));
        }

        $view = DocumentView::query()->find($aggregateId);

        if ($view === null) {
            throw new \LogicException(sprintf(
                'Release [%s] stages page document [%s] that has no live projection row; release-created pages are not supported yet.',
                $releaseId,
                $aggregateId,
            ));
        }

        $timestamp = ($recordedAt ?? CarbonImmutable::now('UTC'))->format('Y-m-d H:i:s.u');
        $previewPayload = $aggregate->draftPayload() ?? $aggregate->currentPayload() ?? [];

        // Sanctioned release-driver write of the release_* preview columns (see cleanup()).
        // @phpstan-ignore-next-line photon.directWrite
        DB::table('photon_document_views')
            ->where('id', $aggregateId)
            ->update([
                'release_payload' => $this->encodeJson([
                    'release_id' => $releaseId,
                    'payload' => $previewPayload,
                ]),
                'release_aggregate_version' => $aggregate->version(),
                'updated_at' => $timestamp,
            ]);

        // Sanctioned release-driver write of the shared release_contents index row.
        // @phpstan-ignore-next-line photon.directWrite
        DB::table('release_contents')->updateOrInsert(
            [
                'release_id' => $releaseId,
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
            ],
            [
                'summary' => $this->encodeJson([
                    'name' => $this->previewName($previewPayload, $view),
                    'route' => is_string($previewPayload['route'] ?? null) ? $previewPayload['route'] : (string) $view->route,
                    'page_key' => (string) $view->page_key,
                    'status' => $aggregate->status(),
                ]),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $previewPayload
     */
    private function previewName(array $previewPayload, DocumentView $view): string
    {
        $name = $previewPayload['name'] ?? null;

        if (is_string($name) && trim($name) !== '') {
            return trim($name);
        }

        return (string) $view->name;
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
