# 0015: DocumentBody aggregate split deferred to v2

**Status:** Accepted
**Date:** 2026-05-18
**Context:** versioned-state-plan.md §17.1 "silent trap"

---

## Context

`versioned-state-plan.md §17.1` calls out a silent trap: if document metadata
and CRDT (Y.Doc) content share a single `Document` aggregate with a single
`aggregate_version` counter, real-time co-editing makes every keystroke bump
the counter. Anyone editing metadata in parallel will hit `ConcurrencyException`
on every save.

The plan's mitigation is to split `Document` into two aggregates:

- `Document` — metadata, publish state, references, slow change rate.
  Standard optimistic concurrency via `aggregate_version`.
- `DocumentBody` — CRDT content, applied via `DocumentBodyApplied(yjs_update_blob)`
  events. Does **not** use `aggregate_version` for optimistic concurrency
  because Yjs CRDT semantics make conflict detection irrelevant.

The current implementation keeps them merged. `DocumentBodyView` exists as a
read model (guarded by `ReadOnlyProjection`) but there is no separate
aggregate, command surface, or version counter.

## Decision

The DocumentBody aggregate split is **deferred to v2**.

Real-time multi-user co-editing of document bodies is **not** part of v1
scope. The current single-aggregate `Document` is sufficient for:

- Single-author editing (one user mutates body, others view).
- Optimistic-locking semantics for metadata changes.
- Manual save flows where keystroke-rate version bumps do not occur.

The trap is real, but it only triggers when CRDT updates are emitted at
keystroke frequency. v1 ships with manual save → no trap.

## Consequences

- v1 must **not** wire any high-frequency `DocumentBodyApplied` emitter into
  the existing `Document` aggregate. If a feature needs to push frequent body
  updates, it must first land the aggregate split.
- v2 plan must include:
  1. New `DocumentBody` aggregate with its own command surface and event types.
  2. Migration from existing merged write path (split by introducing a new
     append-only stream for body events keyed by the document id).
  3. UI adjustments so metadata save and body save use distinct commands.
- Anyone enabling real-time co-editing on top of v1 will hit `ConcurrencyException`
  storms. That is the intentional cost of deferral and the signal that the
  v2 split must land first.

## References

- versioned-state-plan.md §17.1 (silent trap)
- ADR-0014 (non-ES perimeter) — DocumentBodyView remains read-only projection
