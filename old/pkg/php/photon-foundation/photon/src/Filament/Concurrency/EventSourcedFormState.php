<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Concurrency;

use Illuminate\Database\Eloquent\Model;

final class EventSourcedFormState
{
    private const STATE_KEY = 'expected_aggregate_versions';

    private const DEFAULT_SCOPE = 'default';

    private const VERSION_CONTEXT_DRAFT = 'draft';

    private const VERSION_CONTEXT_CURRENT = 'current';

    private const VERSION_CONTEXT_RELEASE = 'release';

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function mergeExpectedAggregateVersion(
        object $component,
        Model $record,
        array $data,
        ?string $scope = null,
        array $metadata = [],
    ): array {
        $data['expected_aggregate_version'] = $this->captureExpectedAggregateVersion($component, $record, $scope, $metadata);

        return $data;
    }

    public function captureExpectedAggregateVersion(object $component, Model $record, ?string $scope = null, array $metadata = []): int
    {
        $scopeKey = $this->normalizeScope($scope);
        $state = $this->state($component);
        $recordKey = $this->recordKey($record);

        if (isset($state[self::STATE_KEY][$scopeKey]) && is_array($state[self::STATE_KEY][$scopeKey])) {
            $stored = $state[self::STATE_KEY][$scopeKey];

            if (($stored['record_key'] ?? null) === $recordKey && is_int($stored['expected_aggregate_version'] ?? null)) {
                return $stored['expected_aggregate_version'];
            }
        }

        $version = $this->aggregateVersionForRecord($record, $metadata);

        return $this->storeExpectedAggregateVersion($component, $record, $version, $scopeKey, $metadata);
    }

    public function reloadExpectedAggregateVersion(object $component, Model $record, ?string $scope = null, array $metadata = []): int
    {
        $version = $this->aggregateVersionForRecord($record, $metadata);

        return $this->storeExpectedAggregateVersion($component, $record, $version, $scope, $metadata);
    }

    public function storeExpectedAggregateVersion(
        object $component,
        Model $record,
        int $expectedAggregateVersion,
        ?string $scope = null,
        array $metadata = [],
    ): int {
        $scopeKey = $this->normalizeScope($scope);
        $state = $this->state($component);
        $existingMetadata = [];

        if (isset($state[self::STATE_KEY][$scopeKey]['metadata']) && is_array($state[self::STATE_KEY][$scopeKey]['metadata'])) {
            $existingMetadata = $state[self::STATE_KEY][$scopeKey]['metadata'];
        }

        $state[self::STATE_KEY][$scopeKey] = [
            'record_key' => $this->recordKey($record),
            'expected_aggregate_version' => $expectedAggregateVersion,
            'metadata' => $this->mergeMetadata($existingMetadata, $metadata),
        ];
        $this->writeState($component, $state);

        return $expectedAggregateVersion;
    }

    public function expectedAggregateVersion(object $component, ?string $scope = null): ?int
    {
        $scopeKey = $this->normalizeScope($scope);
        $state = $this->state($component);
        $stored = $state[self::STATE_KEY][$scopeKey]['expected_aggregate_version'] ?? null;

        return is_int($stored) ? $stored : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(object $component, ?string $scope = null): array
    {
        $scopeKey = $this->normalizeScope($scope);
        $state = $this->state($component);
        $stored = $state[self::STATE_KEY][$scopeKey]['metadata'] ?? [];

        return is_array($stored) ? $stored : [];
    }

    public function lastRecordedEventId(object $component, ?string $scope = null): ?string
    {
        $token = $this->metadata($component, $scope)['last_recorded_event_id'] ?? null;

        if (! is_string($token)) {
            return null;
        }

        $token = trim($token);

        return $token === '' ? null : $token;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function storeLastRecordedEventId(
        object $component,
        Model $record,
        ?string $lastRecordedEventId,
        ?string $scope = null,
        array $metadata = [],
    ): ?string {
        $token = is_string($lastRecordedEventId) ? trim($lastRecordedEventId) : '';

        if ($token === '') {
            $expectedAggregateVersion = $this->expectedAggregateVersion($component, $scope)
                ?? $this->aggregateVersionForRecord($record, $metadata);
            $metadata = $this->metadata($component, $scope);
            $metadata['last_recorded_event_id'] = null;
            $this->storeExpectedAggregateVersion($component, $record, $expectedAggregateVersion, $scope, $metadata);

            return null;
        }

        $expectedAggregateVersion = $this->expectedAggregateVersion($component, $scope)
            ?? $this->aggregateVersionForRecord($record, $metadata);

        $metadata['last_recorded_event_id'] = $token;
        $this->storeExpectedAggregateVersion($component, $record, $expectedAggregateVersion, $scope, $metadata);

        return $token;
    }

    public function scopeForRelationManager(Model $ownerRecord, string $relationship): string
    {
        return sprintf('relation:%s:%s', $this->recordKey($ownerRecord), $relationship);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(object $component): array
    {
        $state = $component->photonEventSourcedFormState ?? [];

        return is_array($state) ? $state : [];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function writeState(object $component, array $state): void
    {
        $component->photonEventSourcedFormState = $state;
    }

    private function normalizeScope(?string $scope): string
    {
        return $scope === null || $scope === '' ? self::DEFAULT_SCOPE : $scope;
    }

    private function recordKey(Model $record): string
    {
        return (string) ($record->getKey() ?? spl_object_id($record));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function aggregateVersionForRecord(Model $record, array $metadata = []): int
    {
        $version = $metadata['expected_aggregate_version'] ?? null;

        if (is_numeric($version)) {
            return max(0, (int) $version);
        }

        return match ($metadata['version_context'] ?? self::VERSION_CONTEXT_DRAFT) {
            self::VERSION_CONTEXT_CURRENT => $this->versionFromColumns(
                $record,
                ['current_aggregate_version', 'version', 'aggregate_version'],
            ),
            self::VERSION_CONTEXT_RELEASE => throw new \LogicException(
                'Release version context requires explicit expected_aggregate_version metadata.',
            ),
            default => $this->versionFromColumns(
                $record,
                ['draft_aggregate_version', 'current_aggregate_version', 'version', 'aggregate_version'],
            ),
        };
    }

    /**
     * @param  list<string>  $columns
     */
    private function versionFromColumns(Model $record, array $columns): int
    {
        foreach ($columns as $column) {
            $value = $record->getAttribute($column);

            if (is_numeric($value)) {
                return max(0, (int) $value);
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function mergeMetadata(array $existing, array $incoming): array
    {
        $merged = array_replace($existing, $incoming);

        if (array_key_exists('last_recorded_event_id', $merged) && $merged['last_recorded_event_id'] === null) {
            unset($merged['last_recorded_event_id']);
        }

        return $merged;
    }
}
