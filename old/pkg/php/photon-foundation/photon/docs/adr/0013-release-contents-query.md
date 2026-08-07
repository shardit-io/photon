# ADR 0013 — `release X contains` uses a denormalized `release_contents` projection

- Status: Accepted (Phase 7.6 read surface now; projector ownership in Phase 8)
- Date: 2026-05-14
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)
- Parent ADR: [0011-cross-aggregate-reads.md](0011-cross-aggregate-reads.md)

## Context

The `release X contains` screen needs one query that lists every
aggregate currently associated with a release. The authoritative source
already exists in the immutable event log via `release_id` on
`photon_events`, surfaced by `EventStore::loadByRelease($releaseId)`.
That event fold is correct for rebuilds and parity checks, but it is the
wrong UI read contract:

- There is no stable JOIN-based equivalent yet because release
  membership spans multiple aggregate families and no existing
  projection table records that cross-aggregate membership.
- Hydrating raw events into UI-specific rows on every screen load would
  make the query contract depend on event shapes instead of a package
  read model.
- Phase 8 needs a concrete denormalization pattern to follow, not a
  fresh design invented during projector implementation.

## Decision

Introduce one package-owned denormalized read model:
`release_contents` queried through
`Init\Photon\VersionedState\Releases\ReleaseContentsProjection`.

### Query contract

- Supported UI read API:
  `ReleaseContentsProjection::query()->where('release_id', $releaseId)`.
- Row identity is
  `(`release_id`, `aggregate_type`, `aggregate_id`)`, so multiple
  release-scoped events for the same aggregate converge to one row.
- The composite unique key doubles as the `release_id` lookup access
  path; no second standalone `release_id` index is maintained.
- `summary` is projector-emitted JSON read payload, not a writable domain
  DTO.

### Authoritative baseline and rebuild key

- `EventStore::loadByRelease($releaseId)` remains the authoritative
  rebuild source and parity baseline.
- The future `ReleaseAwareProjector` rebuild key is `release_id`, so one
  replay-safe rebuild can deterministically replace every row owned by a
  release from the event log alone.
- The projector owns all writes via query-builder `upsert`/`delete`;
  `ReleaseContentsProjection` stays read-only for application code, both
  for model-instance writes and builder mutation paths.

### Cleanup semantics

- Publish/cancel cleanup is scoped to `release_id` only.
- After cleanup, or for an unknown release id, the correct query result
  is an empty `where release_id = ?` set.

## Consequences

- This query is an explicit ADR 0011 denormalization exception: there is
  no acceptable JOIN-first path yet, so the package ships a dedicated
  read surface now.
- The UI reads a stable projection contract instead of event envelopes.
- Phase 8 must supply the missing projector behavior without changing
  the read API introduced here.

## Required follow-up

- Phase 8 adds `ReleaseAwareProjector` as the sole writer to
  `release_contents`.
- Phase 8 adds parity coverage comparing the authoritative
  `loadByRelease()` fold with `ReleaseContentsProjection` rows for the
  same fixture set.
- Phase 8 proves convergence for duplicate live delivery and
  truncate-plus-replay.

## Alternatives considered

- **Keep `EventStore::loadByRelease()` as the UI contract** — rejected:
  authoritative for rebuilds, but too low-level and event-shape-coupled
  for the screen contract.
- **Wait for a JOIN-based read** — rejected: no current projection set
  can answer release membership without inventing the same denormalized
  ownership later.
