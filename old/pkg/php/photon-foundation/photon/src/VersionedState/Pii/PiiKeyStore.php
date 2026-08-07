<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii;

/**
 * Façade over a KeyVaultDriver. Owns the per-subject get/create/destroy API
 * the rest of VersionedState uses; concrete storage (DB / Vault / KMS) lives
 * behind the driver.
 */
final class PiiKeyStore
{
    public function __construct(private readonly KeyVaultDriver $driver) {}

    public function get(string $subject): ?string
    {
        return $this->driver->get($subject);
    }

    public function create(string $subject): string
    {
        return $this->driver->create($subject);
    }

    public function getOrCreate(string $subject): string
    {
        $existing = $this->driver->get($subject);

        if ($existing !== null) {
            return $existing;
        }

        return $this->driver->create($subject);
    }

    public function destroy(string $subject): void
    {
        $this->driver->destroy($subject);
    }

    public function isDestroyed(string $subject): bool
    {
        return $this->driver->isDestroyed($subject);
    }
}
