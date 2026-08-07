<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Audit;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\ReadOnlyProjection;

final class AuditEntry extends Model
{
    use ReadOnlyProjection;

    protected $table = 'photon_events';

    protected $primaryKey = 'event_id';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'append_order' => 'integer',
            'aggregate_version' => 'integer',
            'payload' => 'array',
            'metadata' => 'array',
            'effective_at' => 'datetime',
            'recorded_at' => 'datetime',
            'bumps_aggregate_version' => 'boolean',
        ];
    }

    public function getActorRawAttribute(): ?string
    {
        $actor = $this->metadataValue('actor');

        if ($actor === null) {
            return null;
        }

        if (is_string($actor)) {
            return $actor;
        }

        return json_encode($actor, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function getActorDisplayAttribute(): string
    {
        $actor = $this->normalizedActor();

        foreach ([$actor['label'] ?? null, $actor['id'] ?? null, $actor['value'] ?? null] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return 'System';
    }

    public function getActorTypeAttribute(): ?string
    {
        $value = $this->normalizedActor()['type'] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    public function getActorIdAttribute(): ?string
    {
        $value = $this->normalizedActor()['id'] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    public function getActorLabelAttribute(): ?string
    {
        $value = $this->normalizedActor()['label'] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    public function getIsCorrectionFlagAttribute(): bool
    {
        return (bool) $this->metadataValue('is_correction', false);
    }

    public function getIsLegacyImportedFlagAttribute(): bool
    {
        return EventMetadata::legacyFlagFromValue($this->metadataValue('is_legacy', false));
    }

    public function getCorrectsEventIdAttribute(): ?string
    {
        $value = $this->metadataValue('corrects_event_id');

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    public function getCommandIdAttribute(): ?string
    {
        return $this->stringOrNull($this->metadataValue('command_id'));
    }

    public function getErasedFlagAttribute(): bool
    {
        return (bool) $this->metadataValue('erased', false);
    }

    public function getErasedAtAttribute(): ?DateTimeImmutable
    {
        return $this->dateTimeOrNull($this->metadataValue('erased_at'));
    }

    public function getErasedSubjectAttribute(): ?string
    {
        return $this->stringOrNull($this->metadataValue('erased_subject'));
    }

    /**
     * @return list<string>
     */
    public function getErasedFieldsAttribute(): array
    {
        $value = $this->metadataValue('erased_fields', []);

        return EventMetadata::fromArray([
            'erased_fields' => is_array($value) ? $value : [],
        ])->erasedFields;
    }

    public function getCausationIdAttribute(): ?string
    {
        return $this->stringOrNull($this->metadataValue('causation_id'));
    }

    /**
     * @return array{value:?string,type:?string,id:?string,label:?string}
     */
    public function normalizedActor(): array
    {
        $raw = $this->actor_raw;

        if (! is_string($raw) || trim($raw) === '') {
            return [
                'value' => $raw,
                'type' => null,
                'id' => null,
                'label' => null,
            ];
        }

        $trimmed = trim($raw);
        $decoded = json_decode($trimmed, true);

        if (is_array($decoded)) {
            return [
                'value' => $trimmed,
                'type' => $this->stringOrNull($decoded['type'] ?? null),
                'id' => $this->stringOrNull($decoded['id'] ?? null),
                'label' => $this->stringOrNull($decoded['label'] ?? null),
            ];
        }

        if (preg_match('/^(?<type>[^:|]+):(?<id>[^|]+)\|(?<label>.+)$/', $trimmed, $matches) === 1) {
            return [
                'value' => $trimmed,
                'type' => $this->stringOrNull($matches['type']),
                'id' => $this->stringOrNull($matches['id']),
                'label' => $this->stringOrNull($matches['label']),
            ];
        }

        if (str_starts_with($trimmed, 'migration:')) {
            return [
                'value' => $trimmed,
                'type' => 'migration',
                'id' => substr($trimmed, strlen('migration:')) ?: null,
                'label' => $trimmed,
            ];
        }

        return [
            'value' => $trimmed,
            'type' => null,
            'id' => null,
            'label' => $trimmed,
        ];
    }

    private function metadataValue(string $key, mixed $default = null): mixed
    {
        $metadata = $this->getAttribute('metadata');

        if (! is_array($metadata)) {
            return $default;
        }

        return $metadata[$key] ?? $default;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function dateTimeOrNull(mixed $value): ?DateTimeImmutable
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return new DateTimeImmutable($value);
    }
}
