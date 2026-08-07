<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Console\Support;

final class LegacyProfileStructuredJsonDecoder
{
    /**
     * @param  array<string, mixed>  $fields
     */
    public static function assertFieldsDecodeToArrays(
        string $recordType,
        string $recordId,
        array $fields,
    ): void {
        foreach ($fields as $field => $value) {
            self::assertArrayLikeJson($value, $recordType, $recordId, $field);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function decodeArray(
        mixed $value,
        string $recordType,
        string $recordId,
        string $field,
    ): array {
        self::assertArrayLikeJson($value, $recordType, $recordId, $field);

        if (is_array($value)) {
            return $value;
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private static function assertArrayLikeJson(
        mixed $value,
        string $recordType,
        string $recordId,
        string $field,
    ): void {
        if (is_array($value)) {
            return;
        }

        if (! is_string($value) || trim($value) === '') {
            throw self::malformedArrayException($recordType, $recordId, $field);
        }

        $normalized = trim($value);
        $leadingToken = $normalized[0] ?? '';

        if ($leadingToken !== '{' && $leadingToken !== '[') {
            throw self::malformedArrayException($recordType, $recordId, $field);
        }

        if (function_exists('json_validate')) {
            if (! json_validate($normalized)) {
                throw self::malformedJsonException($recordType, $recordId, $field);
            }

            return;
        }

        try {
            $decoded = json_decode($normalized, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw self::malformedJsonException($recordType, $recordId, $field, $exception);
        }

        if (! is_array($decoded)) {
            throw self::malformedArrayException($recordType, $recordId, $field);
        }
    }

    private static function malformedArrayException(
        string $recordType,
        string $recordId,
        string $field,
    ): \LogicException {
        return new \LogicException(sprintf(
            'Legacy profile %s [%s] has malformed %s: expected a non-null JSON object or array.',
            $recordType,
            $recordId,
            $field,
        ));
    }

    private static function malformedJsonException(
        string $recordType,
        string $recordId,
        string $field,
        ?\JsonException $exception = null,
    ): \LogicException {
        return new \LogicException(sprintf(
            'Legacy profile %s [%s] has malformed %s: expected valid JSON.',
            $recordType,
            $recordId,
            $field,
        ), previous: $exception);
    }
}
