# ADR 0003 — Event store package selection

- Status: Accepted (selection criteria binding; concrete package pinned via PoC in Phase 2)
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

The event store is load-bearing for every aggregate in ADR 0001 and
must coexist with Temporal (ADR 0004), which provides workflow
orchestration. Candidates considered:

- `spatie/laravel-event-sourcing` — mature, but couples projector
  dispatch to the Laravel queue driver.
- `hirethunk/verbs` — modern, lighter, more flexible projector and
  command-bus seams.
- A bespoke thin layer on Postgres + a small command bus.
- A hybrid: thin own layer + selective use of an existing package's
  helpers.

## Decision

**Selection criteria (binding for v1):**

1. **No hard coupling to Laravel queues for projector dispatch.** The
   projector dispatch path must be replaceable with a synchronous
   in-process driver, a Temporal activity, or a custom worker without
   forking the package. This is the **stop-factor**.
2. Append-only event store backed by Postgres (`photon_events`),
   schema controlled by Photon migrations (ADR 0012), not by the
   package's own migration set.
3. Optimistic concurrency on `(aggregate_id, aggregate_version)` driven
   by Photon (ADR 0008), not by package internals that we can't extend
   to skip increments for correction / internal / CRDT-body events.
4. Metadata schema (ADR 0007) is owned by Photon: `command_id`,
   `causation_id`, `correlation_id`, `actor`, `is_internal`,
   `corrects_event_id`, `legacy_source`, `imported_at`,
   `original_record_id`, and `is_legacy` MUST be writable in
   `metadata` on every event without monkey-patching.
5. Upcasters are first-class and run on read, not at write time.
6. Snapshots are pluggable; Photon owns the snapshot table and
   invalidation rules (correction events invalidate, see ADR 0008).
7. Compatible with Temporal: events emitted from a Temporal activity
   land in the same store with the same metadata triad (ADR 0007).

**Default selection:** `hirethunk/verbs` as a baseline + a thin Photon
layer (`Photon\EventSourcing\*`) that owns the schema, command bus,
and projector dispatch contract. If the Phase-2 PoC proves any of the
seven criteria above unmet, the fallback is **a fully bespoke thin
event store** built directly on Postgres (no external ES package).
`spatie/laravel-event-sourcing` is **rejected** for v1 because its
projector dispatch is queue-coupled by default and disabling that
loses too much of the package's value.

The Phase-2 skeleton (slice #2) ships the PoC that confirms or
overrides this default; any override updates this ADR in the same
commit.

## Consequences

- The Photon layer owns schema, IDs, version counter rules, metadata
  triad, and snapshot invalidation. The package (if any) is an
  implementation detail behind a Photon-controlled facade.
- Replacing the package later does not require event re-emission — only
  re-wiring the facade.

## Alternatives considered

- `spatie/laravel-event-sourcing` — rejected: queue coupling violates
  criterion (1) and Temporal compatibility (criterion 7) is awkward.
- Pure bespoke from day one — accepted as a fallback, deferred unless
  PoC blocks `hirethunk/verbs`.
