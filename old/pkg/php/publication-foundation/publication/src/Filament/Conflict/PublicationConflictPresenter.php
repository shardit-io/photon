<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Conflict;

use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEventQuery;
use Init\Publication\Support\PublicationPayload;

final class PublicationConflictPresenter
{
    private ?Publication $latestRecord = null;

    /**
     * @param  array<string, mixed>  $submittedData
     */
    private function __construct(
        private readonly Publication $record,
        private readonly array $submittedData,
        private readonly ConcurrencyException $exception,
        private readonly PublicationEventQuery $events,
        private readonly ?string $baselineEventId = null,
        private readonly string $comparisonSurface = 'published',
        private readonly ?string $releaseId = null,
    ) {}

    /**
     * @param  array<string, mixed>  $submittedData
     */
    public static function for(
        Publication $record,
        array $submittedData,
        ConcurrencyException $exception,
        ?string $baselineEventId = null,
        string $comparisonSurface = 'published',
        ?string $releaseId = null,
    ): self {
        return new self(
            $record,
            $submittedData,
            $exception,
            app(PublicationEventQuery::class),
            $baselineEventId,
            $comparisonSurface,
            $releaseId,
        );
    }

    public function notify(): void
    {
        Notification::make()
            ->danger()
            ->title('Публикация изменилась у другого редактора')
            ->body($this->message())
            ->persistent()
            ->send();
    }

    private function message(): string
    {
        $actor = $this->actorLabel();
        $fields = $this->changedFields();

        if ($fields === []) {
            return sprintf(
                '%s обновил(а) публикацию. Ваши введенные данные сохранены в форме, обновите запись и проверьте изменения.',
                $actor,
            );
        }

        return sprintf(
            '%s изменил(а): %s. Ваши введенные данные сохранены в форме, обновите запись и повторите действие.',
            $actor,
            implode(', ', $fields),
        );
    }

    private function actorLabel(): string
    {
        $publicationId = (string) $this->record->getKey();
        $rows = is_string($this->baselineEventId) && $this->baselineEventId !== ''
            ? $this->events->divergentEventRows($publicationId, $this->baselineEventId, 2)
            : [];

        $labels = collect($rows)
            ->map(fn (object $row): ?string => $this->actorLabelFromMetadata($row->metadata ?? null))
            ->filter(fn (?string $label): bool => is_string($label) && $label !== '')
            ->unique()
            ->values();

        if ($labels->count() > 1) {
            return 'Несколько редакторов';
        }

        if ($labels->count() === 1) {
            return (string) $labels->first();
        }

        $row = DB::table(EventStore::TABLE)
            ->where('aggregate_type', $this->exception->aggregateType)
            ->where('aggregate_id', $this->exception->aggregateId)
            ->when(
                $this->comparisonSurface === 'release' && is_string($this->releaseId) && $this->releaseId !== '',
                fn ($query) => $query->where('release_id', $this->releaseId),
                fn ($query) => $query->whereNull('release_id'),
            )
            ->where('aggregate_version', $this->exception->actualVersion)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->first(['metadata']);

        $label = $this->actorLabelFromMetadata($row->metadata ?? null);

        if ($label === null) {
            return 'Другой редактор';
        }

        return $label;
    }

    private function actorLabelFromMetadata(mixed $rawMetadata): ?string
    {
        if (! is_string($rawMetadata) || $rawMetadata === '') {
            return null;
        }

        $metadata = json_decode($rawMetadata, true);
        $actor = is_array($metadata) ? ($metadata['actor'] ?? null) : null;

        if (! is_string($actor) || $actor === '') {
            return null;
        }

        $decoded = json_decode($actor, true);

        if (is_array($decoded) && is_string($decoded['label'] ?? null) && $decoded['label'] !== '') {
            return $decoded['label'];
        }

        if (str_contains($actor, '|')) {
            return trim((string) str($actor)->after('|'));
        }

        return $actor;
    }

    /**
     * @return list<string>
     */
    private function changedFields(): array
    {
        $latestRecord = $this->latestRecord();
        [$expectedPayload, $expectedSlug] = $this->expectedBaseline();

        $fields = $this->diffPayloadFields(
            PublicationPayload::normalize($expectedPayload),
            PublicationPayload::normalize($this->events->payloadFromRecord($latestRecord, $this->comparisonSurface)),
        );

        if ($expectedSlug !== (string) $latestRecord->slug) {
            $fields[] = 'slug';
        }

        return array_values(array_unique($fields));
    }

    private function latestRecord(): Publication
    {
        if ($this->latestRecord instanceof Publication) {
            return $this->latestRecord;
        }

        $this->latestRecord = Publication::liveQuery()->find($this->record->getKey()) ?? $this->record;

        return $this->latestRecord;
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function expectedBaseline(): array
    {
        if (is_string($this->baselineEventId) && $this->baselineEventId !== '') {
            $state = $this->events->stateAtEvent((string) $this->record->getKey(), $this->baselineEventId, $this->comparisonSurface);

            return [$state['payload'], $state['slug']];
        }

        if (! is_int($this->exception->expectedVersion)) {
            return [$this->events->payloadFromRecord($this->record, $this->comparisonSurface), (string) $this->record->slug];
        }

        $expectedEventId = DB::table(EventStore::TABLE)
            ->where('aggregate_type', $this->exception->aggregateType)
            ->where('aggregate_id', $this->exception->aggregateId)
            ->when(
                $this->comparisonSurface === 'release' && is_string($this->releaseId) && $this->releaseId !== '',
                fn ($query) => $query->where('release_id', $this->releaseId),
                fn ($query) => $query->whereNull('release_id'),
            )
            ->where('aggregate_version', '<=', $this->exception->expectedVersion)
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->value('event_id');

        if (! is_string($expectedEventId) || $expectedEventId === '') {
            if ($this->exception->expectedVersion === 0) {
                $initialEventId = DB::table(EventStore::TABLE)
                    ->where('aggregate_type', $this->exception->aggregateType)
                    ->where('aggregate_id', $this->exception->aggregateId)
                    ->when(
                        $this->comparisonSurface === 'release' && is_string($this->releaseId) && $this->releaseId !== '',
                        fn ($query) => $query->where('release_id', $this->releaseId),
                        fn ($query) => $query->whereNull('release_id'),
                    )
                    ->orderBy('aggregate_version')
                    ->orderBy('recorded_at')
                    ->value('event_id');

                if (is_string($initialEventId) && $initialEventId !== '') {
                    $state = $this->events->stateAtEvent((string) $this->record->getKey(), $initialEventId, $this->comparisonSurface);

                    return [$state['payload'], $state['slug']];
                }
            }

            return [$this->events->payloadFromRecord($this->record, $this->comparisonSurface), (string) $this->record->slug];
        }

        $state = $this->events->stateAtEvent((string) $this->record->getKey(), $expectedEventId, $this->comparisonSurface);

        return [$state['payload'], $state['slug']];
    }

    /**
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>  $current
     * @return list<string>
     */
    private function diffPayloadFields(array $expected, array $current): array
    {
        $fields = [];

        if (($expected['published_at'] ?? null) !== ($current['published_at'] ?? null)) {
            $fields[] = 'published_at';
        }

        $expectedLocales = is_array($expected['locales'] ?? null) ? $expected['locales'] : [];
        $currentLocales = is_array($current['locales'] ?? null) ? $current['locales'] : [];

        foreach (array_unique([...array_keys($expectedLocales), ...array_keys($currentLocales)]) as $locale) {
            foreach (['title', 'excerpt', 'content'] as $field) {
                if (($expectedLocales[$locale][$field] ?? null) !== ($currentLocales[$locale][$field] ?? null)) {
                    $fields[] = sprintf('%s.%s', $locale, $field);
                }
            }
        }

        return $fields;
    }
}
