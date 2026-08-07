# ADR 0008 — Aggregate ID (UUID v7) and version-counter rules

- Status: Accepted (binding)
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

Aggregate IDs and version counters drive concurrency control, snapshot
keys, projection joins, and replay ordering. Wrong choices here are
nearly impossible to fix in production.

## Decision

### Aggregate ID

- **Format: UUID v7** (time-ordered, 128-bit, RFC 9562). ULID is
  acceptable as a fallback in environments where a v7 generator is
  not available, but UUID v7 is the default everywhere in Photon.
- **Why not v4:** v7 sorts naturally by creation time → btree indexes
  on `(aggregate_id, aggregate_version)` are physically clustered →
  replay is sequential I/O, snapshots and read-models page in
  predictably.
- **Generated server-side** by the command bus when a new aggregate
  is created. Clients never invent aggregate IDs.

### Aggregate version counter

- **Monotonic per aggregate**, starting at 1.
- **Used for optimistic concurrency**, not `event_id`.
- Rationale: `event_id` is fragile — any system-emitted event
  (saga health check, snapshot rebuild marker) would otherwise raise
  `ConcurrencyException` on a user form that never had a real
  conflict.

### Events that DO NOT increment `aggregate_version`

The following categories are recorded with the current version
number unchanged (they bypass the optimistic-concurrency counter):

| Category                | Marker on event metadata     | Reason                                                                                          |
| ----------------------- | ---------------------------- | ----------------------------------------------------------------------------------------------- |
| **Correction events**   | `is_correction: true` + `corrects_event_id` | Admin patch that should not interrupt user form sessions on the same aggregate. |
| **CRDT body updates**   | (separate `DocumentBody` aggregate stream — ADR 0001) | DocumentBody has its own counter; metadata's counter is untouched. |
| **System / internal**   | `is_internal: true`          | Saga health checks, snapshot markers, replay watermarks — not user-meaningful state changes.    |
| **Legacy imported**     | `is_legacy: true`            | Bulk historical events written during Profile DAG migration (ADR 0010).                         |

### Concurrency control contract

- Command handler reads current `aggregate_version`.
- New events emitted by the handler are appended at
  `aggregate_version + 1, +2, ...` **except** when their metadata
  marks them with one of the four bypass categories above (in which
  case they are appended at the current version unchanged).
- Append uses a unique constraint on
  `(aggregate_id, aggregate_version, sequence_in_version)` so
  concurrent appends fail loudly.

### `expected_aggregate_version` in UIs

- Filament / Livewire forms capture `expected_aggregate_version` on
  first load and **do not refresh it** on tab switches or relation
  manager navigation. Only an explicit "Refresh" / "Discard
  changes" reloads it. This keeps user editing sessions stable in
  the presence of background corrections.

### Snapshot invalidation

- Snapshots are keyed by `(aggregate_id, aggregate_version)`.
- A correction event invalidates all snapshots whose version is
  greater-or-equal to the corrected event's version. The next read
  rebuilds the snapshot from the event log.
- Internal / legacy-imported events do **not** invalidate snapshots
  (they don't change projected state).

## Consequences

- The four bypass categories are hard-coded into the event base
  class; adding a fifth category requires a new ADR.
- Read models that surface "version number" must be explicit about
  whether they expose the user-meaningful counter (default) or the
  raw event sequence (debug only).

## Alternatives considered

- **`aggregate_version = event_id`** — rejected: any system event
  pollutes user forms.
- **Increment on every event, including correction** — rejected:
  defeats the purpose of correction events; users would see
  unexplained `ConcurrencyException`.
- **Per-aggregate clock from a centralized service** — rejected:
  unnecessary infrastructure.
