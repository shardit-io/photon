<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii;

/**
 * Per-subject key storage contract. The default DB-backed driver bundled with
 * Photon implements this; production deployments swap in a Vault/KMS-backed
 * driver under the same contract via config('photon.versioned_state.pii.driver').
 *
 * Crypto-shredding is irreversible: once destroy() is called for a subject the
 * driver MUST never resurrect the original key material, even when a later
 * create() is attempted with the same subject id.
 */
interface KeyVaultDriver
{
    /**
     * Return raw key bytes for the subject, or null if no key exists or the
     * subject has been destroyed (isDestroyed() distinguishes the two cases).
     */
    public function get(string $subject): ?string;

    /**
     * Create — and persist — a new random key for the subject. Idempotent for
     * a never-destroyed subject (returns the existing key). MUST throw
     * PiiKeyDestroyedException when called for a destroyed subject.
     */
    public function create(string $subject): string;

    /**
     * Crypto-shred the subject. Implementations MUST overwrite the stored key
     * material (e.g. NULL the column) and record the destruction so subsequent
     * get() returns null and isDestroyed() returns true. Idempotent.
     */
    public function destroy(string $subject): void;

    public function isDestroyed(string $subject): bool;
}
