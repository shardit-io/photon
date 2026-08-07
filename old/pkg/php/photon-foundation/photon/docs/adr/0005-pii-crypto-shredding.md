# ADR 0005 — GDPR crypto-shredding strategy and PII field convention

- Status: Accepted (binding for any aggregate carrying PII before launch)
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

The event log is immutable: events cannot be edited or rewritten.
GDPR right-to-erasure requires that an erased subject's personal data
become unrecoverable. The standard event-sourcing answer is
**crypto-shredding**: encrypt PII with a per-subject key and destroy
the key on erasure.

## Decision

### Encryption model

- **Per-subject key.** Every subject (User / Customer / any aggregate
  that owns PII) has a dedicated symmetric key.
- **Encrypt PII fields in event payloads** with that key at write
  time. The ciphertext is what lands in `photon_events.payload`.
- **Erasure = destroy the key.** All subsequent reads of events
  carrying that subject's PII fail decryption; the data is recoverable
  only by parties who already extracted plaintext (which is logged).

### Key custody

- Keys live in a **dedicated keyvault**, not in the application
  database. Acceptable backends in priority order:
  1. HashiCorp Vault (preferred for self-hosted).
  2. AWS KMS (if AWS is the target).
  3. A separately-secured Postgres schema with disk-level
     encryption + restricted role (fallback for dev / small
     deployments).
- Vault choice is environment-specific and configured via
  `config('photon.crypto.keyvault')`.

### PII field convention

- Each event class declares its PII fields explicitly via a
  `public const PII_FIELDS = [...]` array (or an interface returning
  the same list). Implicit PII detection by name is **forbidden**.
- The `metadata.pii_subject_id` field on every PII-bearing event
  identifies whose key encrypts it.
- Events without `PII_FIELDS` are treated as containing no PII.

### Indexed projection columns

- When PII appears in projection columns (e.g. `users.email_index`):
  - On erasure, the column is **NULLed** by default.
  - Hashed indexing (HMAC with a separate, never-erased pepper) is
    permitted only when uniqueness must survive erasure (e.g. dedup
    of "this email already registered" without revealing which).

### Decryption contract

- Reading an event with a destroyed key throws
  `PiiKeyDestroyedException`. Projectors handle this by writing a
  tombstoned row, not by failing the replay.
- Snapshots that pre-date erasure must also be invalidated for the
  affected aggregate (snapshot invalidation contract — see ADR 0008
  cross-reference).

### Compliance reporting

- `php artisan photon:gdpr:erase {subject_id}` produces a compliance
  report enumerating: subject id, key destruction time, projector
  rows updated, events affected (count, by type).

## Consequences

- v1 cannot launch with European users until the keyvault and
  per-event PII conventions are implemented.
- Adding PII to an existing event is a **breaking change** requiring
  upcasting + key reissue strategy; agree before merging.
- Leaking plaintext into logs / metrics defeats the strategy — log
  scrubbing rules MUST blacklist all `PII_FIELDS`.

## Alternatives considered

- **Append "tombstone" events instead of crypto-shredding** —
  rejected: the original PII still sits in the immutable log.
- **Single global key** — rejected: erasure of one subject would
  destroy data for all subjects.
