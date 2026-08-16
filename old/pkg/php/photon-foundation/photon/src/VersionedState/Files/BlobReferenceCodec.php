<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;

final class BlobReferenceCodec
{
    private const PREFIX = 'photon-blob:';

    public static function encode(StagedBlobReference|PermanentBlobReference $reference): string
    {
        $payload = $reference->toArray();

        if (($payload['signature'] ?? null) === null) {
            $payload['signature'] = self::generateSignature($payload);
        }

        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return self::PREFIX.base64_encode($json);
    }

    public static function decode(string $value): StagedBlobReference|PermanentBlobReference
    {
        if (! str_starts_with($value, self::PREFIX)) {
            throw new InvalidArgumentException('Missing photon blob reference prefix (legacy raw keys are no longer supported).');
        }

        $payload = self::performDecodePayload($value);

        if ($payload === null) {
            throw new InvalidArgumentException('Invalid photon blob reference payload.');
        }

        self::verifySignature($payload);

        return match ($payload['kind'] ?? null) {
            'staged' => StagedBlobReference::fromArray($payload),
            'permanent' => PermanentBlobReference::fromArray($payload),
            default => throw new InvalidArgumentException('Unsupported photon blob reference kind.'),
        };
    }

    public static function tryDecode(mixed $value): StagedBlobReference|PermanentBlobReference|null
    {
        if ($value instanceof StagedBlobReference || $value instanceof PermanentBlobReference) {
            return self::isSignatureValid($value->toArray()) ? $value : null;
        }

        if (is_string($value) && str_starts_with($value, self::PREFIX)) {
            $payload = self::performDecodePayload($value);

            if ($payload === null || ! self::isSignatureValid($payload)) {
                return null;
            }

            return match ($payload['kind'] ?? null) {
                'staged' => StagedBlobReference::fromArray($payload),
                'permanent' => PermanentBlobReference::fromArray($payload),
                default => null,
            };
        }

        if (is_array($value) && isset($value['kind'], $value['signature'])) {
            if (! self::isSignatureValid($value)) {
                return null;
            }

            return match ($value['kind'] ?? null) {
                'staged' => StagedBlobReference::fromArray($value),
                'permanent' => PermanentBlobReference::fromArray($value),
                default => null,
            };
        }

        return null;
    }

    private static function generateSignature(array $payload): string
    {
        return hash_hmac('sha256', self::signatureData($payload), self::key());
    }

    private static function verifySignature(array $payload): void
    {
        if (! self::isSignatureValid($payload)) {
            throw new InvalidArgumentException('Invalid signature in blob reference (tampering detected).');
        }
    }

    private static function isSignatureValid(array $payload): bool
    {
        $signature = (string) ($payload['signature'] ?? $payload['sig'] ?? '');

        if ($signature === '') {
            return false;
        }

        if (! hash_equals(self::generateSignature($payload), $signature)) {
            return false;
        }

        // Ownership check to prevent IDOR: if the blob is owned by a specific user,
        // it cannot be used by a guest or a different user.
        $uploadedBy = $payload['uploadedBy'] ?? null;
        if ($uploadedBy !== null) {
            $authId = Auth::id();
            if ($authId === null || (string) $uploadedBy !== (string) $authId) {
                return false;
            }
        }

        return true;
    }

    private static function performDecodePayload(string $value): ?array
    {
        $encoded = substr($value, strlen(self::PREFIX));
        $decoded = base64_decode($encoded, true);

        if ($decoded === false) {
            return null;
        }

        try {
            return json_decode($decoded, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    private static function signatureData(array $payload): string
    {
        // Sign critical fields to prevent tampering with kind, keys, filenames, or sizes
        return json_encode([
            'kind' => $payload['kind'] ?? '',
            'stagingKey' => $payload['stagingKey'] ?? '',
            'key' => $payload['key'] ?? '',
            'originalFilename' => $payload['originalFilename'] ?? '',
            'contentType' => $payload['contentType'] ?? '',
            'sizeBytes' => $payload['sizeBytes'] ?? 0,
            'checksum' => $payload['checksum'] ?? '',
            'uploadedBy' => $payload['uploadedBy'] ?? '',
            'context' => $payload['context'] ?? '',
            'expiresAt' => $payload['expiresAt'] ?? 0,
        ], JSON_THROW_ON_ERROR);
    }

    private static function key(): string
    {
        $key = (string) Config::get('app.key');

        if ($key === '') {
            throw new \RuntimeException('App key not configured; cannot sign/verify blob references.');
        }

        return $key;
    }
}
