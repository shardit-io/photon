<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Upcasters;

use Init\Photon\VersionedState\Upcaster;
use Init\Photon\VersionedState\UpcastsMetadata;

final class DocumentBodyAppliedV1ToV2Upcaster implements Upcaster, UpcastsMetadata
{
    private const INLINE_PREFIX = 'inline://';

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function upcast(array $payload, int $fromVersion): array
    {
        if ($this->containsInlineSnapshot($payload)) {
            throw new \RuntimeException(
                'Legacy inline DocumentBodyApplied rows require photon:document-body:backfill-blob-references before replay.',
            );
        }

        return [
            'snapshot_url' => $this->requireString($payload, ['snapshot_url', 'snapshotUrl'], 'snapshot_url'),
            'size_bytes' => $this->requireInt($payload, ['size_bytes', 'sizeBytes'], 'size_bytes'),
            'checksum' => $this->requireString($payload, ['checksum'], 'checksum'),
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $payloadBefore
     * @param  array<string, mixed>  $payloadAfter
     * @return array<string, mixed>
     */
    public function upcastMetadata(array $metadata, array $payloadBefore, array $payloadAfter, int $fromVersion): array
    {
        $existingLocale = trim(strtolower((string) ($metadata['body_locale'] ?? '')));

        if ($existingLocale !== '') {
            $metadata['body_locale'] = $existingLocale;

            return $metadata;
        }

        $payloadLocale = trim(strtolower((string) ($payloadBefore['locale'] ?? '')));
        $metadata['body_locale'] = $payloadLocale !== '' ? $payloadLocale : 'en';

        return $metadata;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function containsInlineSnapshot(array $payload): bool
    {
        $snapshotUrl = $payload['snapshot_url'] ?? $payload['snapshotUrl'] ?? null;

        if (is_string($snapshotUrl) && str_starts_with($snapshotUrl, self::INLINE_PREFIX)) {
            return true;
        }

        return is_string($payload['yjsUpdateBlob'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function requireString(array $payload, array $keys, string $field): string
    {
        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        throw new \RuntimeException(sprintf('DocumentBodyApplied v1 payload is missing [%s].', $field));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function requireInt(array $payload, array $keys, string $field): int
    {
        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if (is_numeric($value)) {
                return (int) $value;
            }
        }

        throw new \RuntimeException(sprintf('DocumentBodyApplied v1 payload is missing [%s].', $field));
    }
}
