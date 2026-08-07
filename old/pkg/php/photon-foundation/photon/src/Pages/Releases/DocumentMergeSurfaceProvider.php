<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Releases;

use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\DocumentEventQuery;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\Releases\DraftMergeResult;
use Init\Photon\VersionedState\Releases\DraftMergeSurface;
use Init\Photon\VersionedState\Releases\DraftMergeSurfaceProvider;

/**
 * Field-by-field stale-draft merge surface for event-sourced page documents.
 *
 * Mirrors Init\Publication\Releases\PublicationMergeSurfaceProvider but the page
 * document payload ({id, name, route, blocks, …}) IS the merge surface, so there
 * is no locale/translation restructuring — the dotted-path diff/merge runs over
 * the raw payload. Registering this on the Document DraftAwareProjectionRegistration
 * is what lets StaleDraftDetector report requiresManualMerge() and the
 * ResolveDocumentDraftConflict handler resolve a stale page draft (the handler +
 * the Document aggregate's DraftConflictResolved apply already exist).
 *
 * NOTE: the merge MECHANICS (autoRebase/resolveManual/diffPaths/getByPath/setByPath)
 * are intentionally a faithful copy of the publication provider's; extracting a
 * shared `ResolvesDraftMergePaths` trait for both is a follow-up (avoids touching
 * the shipped publication provider in this slice).
 */
final class DocumentMergeSurfaceProvider implements DraftMergeSurfaceProvider
{
    public function __construct(
        private readonly DocumentAggregateHydrator $aggregates,
        private readonly DocumentEventQuery $events,
    ) {}

    public function surface(string $aggregateId, ?string $releaseId = null): ?DraftMergeSurface
    {
        $view = DocumentView::query()->find($aggregateId);

        if (
            ! $view instanceof DocumentView
            || ! is_array($view->draft_payload)
            || ! is_string($view->draft_base_event_id)
            || $view->draft_base_event_id === ''
        ) {
            return null;
        }

        $baseEventId = $view->draft_base_event_id;
        $currentEventId = $this->events->latestEventId($aggregateId) ?? $baseEventId;

        $base = $this->aggregates->loadUpToEvent($aggregateId, $baseEventId)->currentPayload() ?? [];
        $current = is_array($view->current_payload)
            ? $view->current_payload
            : ($this->aggregates->loadUpToEvent($aggregateId, $currentEventId)->currentPayload() ?? []);
        $draft = $view->draft_payload;

        return new DraftMergeSurface(
            aggregateType: DocumentAggregate::TYPE,
            aggregateId: $aggregateId,
            releaseId: $releaseId,
            draftBaseEventId: $baseEventId,
            currentEventId: $currentEventId,
            base: $base,
            current: $current,
            draft: $draft,
            draftChangedPaths: $this->diffPaths($base, $draft),
            releasedChangedPaths: $this->diffPaths($base, $current),
        );
    }

    public function autoRebase(DraftMergeSurface $surface): DraftMergeResult
    {
        $merged = $surface->current;

        foreach ($surface->draftChangedPaths as $path) {
            $this->setByPath($merged, $path, $this->getByPath($surface->draft, $path));
        }

        return $this->resultFromSurface($surface, $merged);
    }

    /**
     * @param  array<string, string>  $fieldSelections
     */
    public function resolveManual(DraftMergeSurface $surface, array $fieldSelections): DraftMergeResult
    {
        $merged = $surface->current;
        $allPaths = array_values(array_unique([
            ...$surface->draftChangedPaths,
            ...$surface->releasedChangedPaths,
        ]));
        $normalizedSelections = [];

        foreach ($allPaths as $path) {
            $draftChanged = in_array($path, $surface->draftChangedPaths, true);
            $releasedChanged = in_array($path, $surface->releasedChangedPaths, true);
            $source = $draftChanged && ! $releasedChanged
                ? 'draft'
                : ($releasedChanged && ! $draftChanged ? 'current' : ($fieldSelections[$path] ?? null));

            if (! in_array($source, ['draft', 'current'], true)) {
                throw new \LogicException(sprintf(
                    'Missing field resolution for conflicting page document path [%s].',
                    $path,
                ));
            }

            $normalizedSelections[$path] = $source;
            $this->setByPath(
                $merged,
                $path,
                $this->getByPath($source === 'draft' ? $surface->draft : $surface->current, $path),
            );
        }

        return $this->resultFromSurface($surface, $merged, $normalizedSelections);
    }

    /**
     * @param  array<string, mixed>  $mergedPayload
     * @param  array<string, string>  $fieldSelections
     */
    private function resultFromSurface(
        DraftMergeSurface $surface,
        array $mergedPayload,
        array $fieldSelections = [],
    ): DraftMergeResult {
        // The page payload IS the surface, so the merged payload is returned as-is;
        // `slug` is audit-only here (the Document aggregate's DraftConflictResolved
        // apply uses only draftPayload + rebasedToEventId).
        $slug = is_string($mergedPayload['route'] ?? null) && $mergedPayload['route'] !== ''
            ? (string) $mergedPayload['route']
            : $surface->aggregateId;

        return new DraftMergeResult(
            aggregateId: $surface->aggregateId,
            slug: $slug,
            draftPayload: $mergedPayload,
            rebasedToEventId: $surface->currentEventId,
            draftChangedPaths: $surface->draftChangedPaths,
            releasedChangedPaths: $surface->releasedChangedPaths,
            fieldSelections: $fieldSelections,
        );
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     * @return list<string>
     */
    private function diffPaths(array $left, array $right, string $prefix = ''): array
    {
        $paths = [];
        $keys = array_values(array_unique([...array_keys($left), ...array_keys($right)]));

        foreach ($keys as $key) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            $leftValue = $left[$key] ?? null;
            $rightValue = $right[$key] ?? null;

            if (is_array($leftValue) && is_array($rightValue) && ! array_is_list($leftValue) && ! array_is_list($rightValue)) {
                $paths = [...$paths, ...$this->diffPaths($leftValue, $rightValue, $path)];

                continue;
            }

            if ($leftValue !== $rightValue) {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function getByPath(array $payload, string $path): mixed
    {
        $segments = explode('.', $path);
        $cursor = $payload;

        foreach ($segments as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return null;
            }

            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function setByPath(array &$payload, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $lastIndex = array_key_last($segments);
        $cursor = &$payload;

        foreach ($segments as $index => $segment) {
            if ($index === $lastIndex) {
                $cursor[$segment] = $value;

                return;
            }

            if (! isset($cursor[$segment]) || ! is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }

            $cursor = &$cursor[$segment];
        }
    }
}
