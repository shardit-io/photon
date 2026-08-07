<?php

declare(strict_types=1);

namespace Init\Publication\Releases;

use Init\Photon\VersionedState\Releases\DraftMergeResult;
use Init\Photon\VersionedState\Releases\DraftMergeSurface;
use Init\Photon\VersionedState\Releases\DraftMergeSurfaceProvider;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEventQuery;
use Init\Publication\Support\PublicationPayload;

final class PublicationMergeSurfaceProvider implements DraftMergeSurfaceProvider
{
    /**
     * @var array<string, bool>
     */
    private const RESERVED_SURFACE_KEYS = [
        'slug' => true,
        'published_at' => true,
        'primary_locale' => true,
        'meta' => true,
    ];

    public function __construct(
        private readonly PublicationEventQuery $events,
    ) {}

    public function surface(string $aggregateId, ?string $releaseId = null): ?DraftMergeSurface
    {
        $publication = Publication::query()
            ->withReleasePlaceholders()
            ->find($aggregateId);

        if (
            ! $publication instanceof Publication
            || ! is_array($publication->draft_payload)
            || ! is_string($publication->draft_base_event_id)
            || $publication->draft_base_event_id === ''
        ) {
            return null;
        }

        $baseEventId = $publication->draft_base_event_id;
        $currentEventId = is_string($releaseId) && $releaseId !== ''
            ? $this->events->latestReleaseEventId($aggregateId, $releaseId) ?? $baseEventId
            : $this->events->latestEventId($aggregateId) ?? $baseEventId;
        $baseState = $this->events->stateAtEvent($aggregateId, $baseEventId, 'published');
        $currentState = $this->events->stateAtEvent(
            $aggregateId,
            $currentEventId,
            is_string($releaseId) && $releaseId !== '' ? 'release' : 'published',
        );
        $draftSurface = $this->surfaceFrom(
            slug: (string) $publication->slug,
            payload: PublicationPayload::normalize($publication->draft_payload),
        );
        $baseSurface = $this->surfaceFrom(
            slug: $baseState['slug'],
            payload: PublicationPayload::normalize($baseState['payload']),
        );
        $currentSurface = $this->surfaceFrom(
            slug: $currentState['slug'],
            payload: PublicationPayload::normalize($currentState['payload']),
        );

        return new DraftMergeSurface(
            aggregateType: PublicationAggregate::TYPE,
            aggregateId: $aggregateId,
            releaseId: $releaseId,
            draftBaseEventId: $baseEventId,
            currentEventId: $currentEventId,
            base: $baseSurface,
            current: $currentSurface,
            draft: $draftSurface,
            draftChangedPaths: $this->diffPaths($baseSurface, $draftSurface),
            releasedChangedPaths: $this->diffPaths($baseSurface, $currentSurface),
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
                    'Missing field resolution for conflicting publication path [%s].',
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
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function surfaceFrom(string $slug, array $payload): array
    {
        $surface = [
            'slug' => $slug,
            'published_at' => $payload['published_at'] ?? null,
            'primary_locale' => $payload['primary_locale'] ?? null,
            'meta' => is_array($payload['meta'] ?? null) ? $payload['meta'] : [],
        ];

        foreach ((array) ($payload['locales'] ?? []) as $locale => $translation) {
            if (! is_array($translation)) {
                continue;
            }

            $surface[$locale] = [
                'title' => $translation['title'] ?? null,
                'excerpt' => $translation['excerpt'] ?? null,
                'content' => $translation['content'] ?? null,
            ];
        }

        return $surface;
    }

    /**
     * @param  array<string, mixed>  $surface
     * @param  array<string, string>  $fieldSelections
     */
    private function resultFromSurface(
        DraftMergeSurface $surface,
        array $mergedSurface,
        array $fieldSelections = [],
    ): DraftMergeResult {
        return new DraftMergeResult(
            aggregateId: $surface->aggregateId,
            slug: (string) ($mergedSurface['slug'] ?? ''),
            draftPayload: $this->payloadFromSurface($mergedSurface),
            rebasedToEventId: $surface->currentEventId,
            draftChangedPaths: $surface->draftChangedPaths,
            releasedChangedPaths: $surface->releasedChangedPaths,
            fieldSelections: $fieldSelections,
        );
    }

    /**
     * @param  array<string, mixed>  $surface
     * @return array<string, mixed>
     */
    private function payloadFromSurface(array $surface): array
    {
        $payload = [
            'locales' => [],
            'meta' => is_array($surface['meta'] ?? null) ? $surface['meta'] : [],
        ];

        if (($surface['published_at'] ?? null) !== null) {
            $payload['published_at'] = $surface['published_at'];
        }

        if (($surface['primary_locale'] ?? null) !== null) {
            $payload['primary_locale'] = $surface['primary_locale'];
        }

        foreach ($surface as $key => $value) {
            if (isset(self::RESERVED_SURFACE_KEYS[$key]) || ! is_array($value)) {
                continue;
            }

            $payload['locales'][$key] = [
                'title' => $value['title'] ?? null,
                'excerpt' => $value['excerpt'] ?? null,
                'content' => $value['content'] ?? null,
            ];
        }

        return PublicationPayload::normalize($payload);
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
     * @param  array<string, mixed>  $surface
     */
    private function getByPath(array $surface, string $path): mixed
    {
        $segments = explode('.', $path);
        $cursor = $surface;

        foreach ($segments as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return null;
            }

            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /**
     * @param  array<string, mixed>  $surface
     */
    private function setByPath(array &$surface, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $lastIndex = array_key_last($segments);
        $cursor = &$surface;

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
