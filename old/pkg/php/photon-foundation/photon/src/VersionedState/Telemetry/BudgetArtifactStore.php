<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class BudgetArtifactStore
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function write(array $payload): ?string
    {
        $path = $this->path();

        if ($path === null) {
            return null;
        }

        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create performance budget artifact directory [%s].', $directory));
        }

        file_put_contents($path, (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $path;
    }

    /**
     * @return array{
     *   path:?string,
     *   state:'missing'|'fresh'|'stale'|'invalid',
     *   generated_at:?string,
     *   age_seconds:?int,
     *   stale_after_seconds:int,
     *   payload:?array<string,mixed>
     * }
     */
    public function inspect(): array
    {
        $path = $this->path();
        $staleAfter = $this->staleAfterSeconds();

        if ($path === null || ! is_file($path)) {
            return [
                'path' => $path,
                'state' => 'missing',
                'generated_at' => null,
                'age_seconds' => null,
                'stale_after_seconds' => $staleAfter,
                'payload' => null,
            ];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            return [
                'path' => $path,
                'state' => 'invalid',
                'generated_at' => null,
                'age_seconds' => null,
                'stale_after_seconds' => $staleAfter,
                'payload' => null,
            ];
        }

        $generatedAt = $this->generatedAt($path, $decoded);

        if (! $generatedAt instanceof DateTimeImmutable) {
            return [
                'path' => $path,
                'state' => 'invalid',
                'generated_at' => null,
                'age_seconds' => null,
                'stale_after_seconds' => $staleAfter,
                'payload' => $decoded,
            ];
        }

        $ageSeconds = max(0, time() - $generatedAt->getTimestamp());

        return [
            'path' => $path,
            'state' => $ageSeconds > $staleAfter ? 'stale' : 'fresh',
            'generated_at' => $generatedAt->format(DATE_ATOM),
            'age_seconds' => $ageSeconds,
            'stale_after_seconds' => $staleAfter,
            'payload' => $decoded,
        ];
    }

    private function path(): ?string
    {
        $configured = config('photon.versioned_state.perf_budget.artifact_path');

        if (! is_string($configured)) {
            return null;
        }

        $configured = trim($configured);

        return $configured === '' ? null : $configured;
    }

    private function staleAfterSeconds(): int
    {
        return max(1, (int) config('photon.versioned_state.perf_budget.artifact_stale_after_seconds', 86400));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function generatedAt(string $path, array $payload): ?DateTimeImmutable
    {
        $value = $payload['generatedAt'] ?? null;

        if (is_string($value) && trim($value) !== '') {
            try {
                return new DateTimeImmutable($value, new DateTimeZone('UTC'));
            } catch (\Throwable) {
                return null;
            }
        }

        $mtime = filemtime($path);

        if (! is_int($mtime) && ! is_float($mtime)) {
            return null;
        }

        return (new DateTimeImmutable('@'.(string) $mtime))->setTimezone(new DateTimeZone('UTC'));
    }
}
