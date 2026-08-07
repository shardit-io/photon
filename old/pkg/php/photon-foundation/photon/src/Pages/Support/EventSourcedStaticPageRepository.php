<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotDescriptor;
use Init\Photon\Pages\Crdt\PrefetchedDocumentBodySnapshot;
use Init\Photon\Pages\Crdt\YDocBlobStore;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\Support\PhotonLocalizedDocument;
use Init\Photon\VersionedState\References\Reference;
use Init\Photon\VersionedState\References\ReferenceRepository;

final class EventSourcedStaticPageRepository
{
    public function __construct(
        private readonly PhotonLocalizedDocument $localizedDocument,
        private readonly YDocBlobStore $blobStore,
        private readonly YDocSnapshotter $snapshotter,
        private readonly ReferenceRepository $references,
    ) {}

    /**
     * @return array<string, PhotonDocumentData>
     */
    public function all(?string $locale = null): array
    {
        $resolvedLocale = $this->locale($locale);
        $views = DocumentView::query()->orderBy('route')->get()->all();
        $references = $this->bodyReferences($views);
        $bodyViews = $this->bodyViews($references);
        $documents = [];

        foreach ($views as $view) {
            $documents[(string) $view->page_key] = $this->assemble($view, $resolvedLocale, $references, $bodyViews);
        }

        return $documents;
    }

    public function findByPageKey(string $pageKey, ?string $locale = null): ?PhotonDocumentData
    {
        $view = $this->findViewByPageKey($pageKey);

        return $view === null ? null : $this->assemble($view, $this->locale($locale));
    }

    public function findByPath(string $path, ?string $locale = null): ?PhotonDocumentData
    {
        $view = DocumentView::query()->where('route', $path)->first();

        return $view === null ? null : $this->assemble($view, $this->locale($locale));
    }

    public function findViewByPageKey(string $pageKey): ?DocumentView
    {
        return DocumentView::query()->where('page_key', $pageKey)->first();
    }

    public function findViewByPath(string $path): ?DocumentView
    {
        return DocumentView::query()->where('route', $path)->first();
    }

    /**
     * @param  array<string, Reference>  $references
     * @param  array<string, DocumentBodyView>  $bodyViews
     */
    public function assemble(DocumentView $view, ?string $locale = null, array $references = [], array $bodyViews = []): PhotonDocumentData
    {
        $resolvedLocale = $this->locale($locale);
        $bodyReference = $references[(string) $view->body_ref_id] ?? $this->resolveBodyReference($view);
        $bodyView = $this->bodyViewForReference($bodyReference, $bodyViews);
        $defaultLocale = $this->defaultLocale();
        $descriptor = $this->resolveBodySnapshot($bodyView, $resolvedLocale, $defaultLocale);
        $prefetchedSnapshot = $descriptor instanceof DocumentBodySnapshotDescriptor
            ? $this->blobStore->prefetch($descriptor)
            : null;
        $metadata = $this->localizedDocument->projectDocument(
            is_array($view->document_payload) ? $view->document_payload : [],
            $resolvedLocale,
            $defaultLocale,
        );

        return PhotonDocumentData::createFromPayload([
            ...$metadata,
            'blocks' => $descriptor instanceof DocumentBodySnapshotDescriptor && $prefetchedSnapshot !== null
                ? $this->materializeBlocks($descriptor, $prefetchedSnapshot)
                : [],
        ]);
    }

    public function resolveBodyAggregateId(DocumentView $view): ?string
    {
        $reference = $this->resolveBodyReference($view);

        if ($reference?->targetAggregateType !== DocumentBody::TYPE) {
            return null;
        }

        return $reference->targetAggregateId;
    }

    public function resolveBodyReference(DocumentView $view): ?Reference
    {
        $referenceId = $view->body_ref_id;

        if (! is_string($referenceId) || trim($referenceId) === '') {
            return null;
        }

        return $this->references->find($referenceId);
    }

    private function resolveBodySnapshot(?DocumentBodyView $bodyView, string $locale, string $defaultLocale): ?DocumentBodySnapshotDescriptor
    {
        $localeSnapshots = is_array($bodyView?->locale_snapshots) ? $bodyView->locale_snapshots : [];

        foreach ([$locale, $defaultLocale] as $candidate) {
            $descriptor = DocumentBodySnapshotDescriptor::fromArray((array) ($localeSnapshots[$candidate] ?? []));

            if ($descriptor instanceof DocumentBodySnapshotDescriptor) {
                return $descriptor;
            }
        }

        foreach ($localeSnapshots as $snapshot) {
            $descriptor = DocumentBodySnapshotDescriptor::fromArray((array) $snapshot);

            if ($descriptor instanceof DocumentBodySnapshotDescriptor) {
                return $descriptor;
            }
        }

        return null;
    }

    private function locale(?string $locale): string
    {
        $normalized = trim(strtolower((string) ($locale ?? config('app.locale', 'en'))));

        return $normalized === '' ? 'en' : $normalized;
    }

    private function defaultLocale(): string
    {
        return $this->locale((string) config('app.fallback_locale', 'en'));
    }

    /**
     * @param  list<DocumentView>  $views
     * @return array<string, Reference>
     */
    private function bodyReferences(array $views): array
    {
        $referenceIds = [];

        foreach ($views as $view) {
            if (is_string($view->body_ref_id) && trim($view->body_ref_id) !== '') {
                $referenceIds[] = $view->body_ref_id;
            }
        }

        return $this->references->findMany($referenceIds);
    }

    /**
     * @param  array<string, Reference>  $references
     * @return array<string, DocumentBodyView>
     */
    private function bodyViews(array $references): array
    {
        $bodyIds = [];

        foreach ($references as $reference) {
            if ($reference->targetAggregateType === DocumentBody::TYPE && is_string($reference->targetAggregateId) && trim($reference->targetAggregateId) !== '') {
                $bodyIds[] = $reference->targetAggregateId;
            }
        }

        if ($bodyIds === []) {
            return [];
        }

        /** @var array<string, DocumentBodyView> $views */
        $views = DocumentBodyView::query()
            ->whereIn('id', array_values(array_unique($bodyIds)))
            ->get()
            ->keyBy('id')
            ->all();

        return $views;
    }

    /**
     * @param  array<string, DocumentBodyView>  $bodyViews
     */
    private function bodyViewForReference(?Reference $reference, array $bodyViews = []): ?DocumentBodyView
    {
        if ($reference?->targetAggregateType !== DocumentBody::TYPE || ! is_string($reference->targetAggregateId) || trim($reference->targetAggregateId) === '') {
            return null;
        }

        if ($bodyViews !== []) {
            return $bodyViews[$reference->targetAggregateId] ?? null;
        }

        return DocumentBodyView::query()->find($reference->targetAggregateId);
    }

    private function materializeBlocks(
        DocumentBodySnapshotDescriptor $descriptor,
        PrefetchedDocumentBodySnapshot $prefetchedSnapshot,
    ): array {
        return $this->snapshotter->decodeBlocks(
            $prefetchedSnapshot->contents(),
        );
    }

    /**
     * Materialize the blocks of a DocumentBody aggregate DIRECTLY by id for the
     * EXACT locale (no Reference, no any-locale fallback). A1/P4-profile Slice 4 —
     * a profile-branch page's body is a PER-BRANCH DocumentBody addressed off the
     * branch row (published_body_descriptor), NOT via the shadow's shared body_ref,
     * so the per-branch serve resolves it by aggregate id rather than through
     * assemble()/the Reference. Returns [] when the body view or the exact-locale
     * snapshot is missing/unreadable — the caller falls back to the tree, never
     * serving a blank or another locale's body.
     *
     * @return array<int, array<string, mixed>>
     */
    public function blocksForBodyAggregate(string $bodyAggregateId, string $locale): array
    {
        if (trim($bodyAggregateId) === '') {
            return [];
        }

        $bodyView = DocumentBodyView::query()->find($bodyAggregateId);
        $snapshots = is_array($bodyView?->locale_snapshots) ? $bodyView->locale_snapshots : [];
        $descriptor = DocumentBodySnapshotDescriptor::fromArray((array) ($snapshots[$this->locale($locale)] ?? []));

        if (! $descriptor instanceof DocumentBodySnapshotDescriptor) {
            return [];
        }

        // prefetch() returns a non-null snapshot (or throws on an unreadable blob,
        // which the caller's try/catch turns into a tree fall-back).
        return $this->materializeBlocks($descriptor, $this->blobStore->prefetch($descriptor));
    }
}
