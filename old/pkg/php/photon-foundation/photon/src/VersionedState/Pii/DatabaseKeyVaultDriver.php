<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Init\Photon\VersionedState\Pii\Exceptions\PiiKeyDestroyedException;

/**
 * Default DB-backed KeyVaultDriver. Suitable for dev / single-node prod;
 * production multi-node deployments should swap in a Vault/KMS driver under
 * the same contract.
 *
 * Schema (pii_keys):
 *   subject       string  PK
 *   key_material  binary  nullable (NULL = crypto-shredded)
 *   created_at    timestamp
 *   destroyed_at  timestamp nullable
 *
 * destroy() sets key_material = NULL and stamps destroyed_at — the row is
 * never deleted, preserving an audit-trail that the subject existed and was
 * shredded.
 */
final class DatabaseKeyVaultDriver implements KeyVaultDriver
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly string $table = 'pii_keys',
    ) {}

    public function get(string $subject): ?string
    {
        $row = $this->db->table($this->table)->where('subject', $subject)->first();

        if ($row === null) {
            return null;
        }

        $encoded = $row->key_material ?? null;

        if ($encoded === null) {
            return null;
        }

        $decoded = base64_decode((string) $encoded, true);

        return $decoded === false ? null : $decoded;
    }

    public function create(string $subject): string
    {
        return $this->db->transaction(function () use ($subject): string {
            $row = $this->db->table($this->table)
                ->where('subject', $subject)
                ->lockForUpdate()
                ->first();

            if ($row !== null && $row->destroyed_at !== null) {
                throw PiiKeyDestroyedException::for($subject);
            }

            if ($row !== null && $row->key_material !== null) {
                $decoded = base64_decode((string) $row->key_material, true);
                if ($decoded !== false) {
                    return $decoded;
                }
            }

            $key = sodium_crypto_aead_xchacha20poly1305_ietf_keygen();
            $now = Carbon::now();

            $this->db->table($this->table)->insert([
                'subject' => $subject,
                'key_material' => base64_encode($key),
                'created_at' => $now,
                'destroyed_at' => null,
            ]);

            return $key;
        });
    }

    public function destroy(string $subject): void
    {
        $now = Carbon::now();

        $updated = $this->db->table($this->table)
            ->where('subject', $subject)
            ->update([
                'key_material' => null,
                'destroyed_at' => $now,
            ]);

        if ($updated > 0) {
            return;
        }

        try {
            $this->db->table($this->table)->insert([
                'subject' => $subject,
                'key_material' => null,
                'created_at' => $now,
                'destroyed_at' => $now,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isDuplicateKeyViolation($exception)) {
                throw $exception;
            }
        }
    }

    public function isDestroyed(string $subject): bool
    {
        $row = $this->db->table($this->table)->where('subject', $subject)->first();

        return $row !== null && $row->destroyed_at !== null;
    }

    private function isDuplicateKeyViolation(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505';
    }
}
