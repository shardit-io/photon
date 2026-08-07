# ADR 0009 — Publication is the v1 event-sourcing pilot vertical

- Status: Accepted
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

Migrating every existing aggregate to event sourcing in one phase is
high-risk and would mix framework debugging with domain debugging. We
need a pilot vertical that exercises the full ES toolkit on real
behavior, without legacy data complications, before broader migration.

## Decision

**Publication is the v1 pilot.**

### Why Publication

- Real lifecycle — `PublicationCreated` → `PublicationDrafted` →
  `PublicationPublished` → `PublicationArchived` → `PublicationRestored`.
- Exercises corrections (`PublicationCorrected`) — corrections must not
  bump aggregate version (ADR 0008) and projections must reflect
  corrected state.
- No legacy data to import → no `is_legacy` confusion in the
  first end-to-end run.
- Real binary attachments → exercises two-phase upload (ADR 0006).
- Surfaces in Filament with revision history, drafts, and corrections
  → exercises the `EventSourcedResource` UX surface.

### Why Settings is NOT the pilot

- Singleton, no real lifecycle.
- History is uninteresting.
- Doesn't exercise drafts, releases, restore, corrections.
- Will be migrated easily after Publication, with the framework already
  hardened.

### Done criteria for the pilot

The pilot is "done" when, against Publication only:

1. Full lifecycle round-trips through the event log without bypassing
   the command bus.
2. Revision history → restore → archive → restore → correction works
   in Filament UI; second concurrent editor does NOT receive
   `ConcurrencyException` for an unrelated correction (ADR 0008).
3. Snapshots are created lazily, replay starts from the latest snapshot,
   correction invalidates the relevant snapshot.
4. Two-phase upload happy path and failure path both leave a clean
   bucket (ADR 0006).
5. AuditQuery answers "who changed this publication, when, why, in
   which release" in three clicks (ADR 0007 + Phase 13 surface).
6. Replay of all Publication events from epoch reconstructs identical
   projection rows.

### Order of remaining migrations (post-pilot)

1. Settings (singleton, easy).
2. Products / Pages.
3. Profile DAG (hardest — see ADR 0010).
4. Cart / Order (commerce).

This sequence is a guideline, not a binding decision; only the pilot
selection is binding.

## Consequences

- Publication-specific work in Phase 6 doubles as framework hardening.
- Bugs found during pilot get fixed in the framework, not papered over
  inside the Publication vertical.

## Alternatives considered

- **Settings as pilot** — rejected (see above).
- **Pages as pilot** — rejected: existing legacy data + routing mixes
  framework bugs with migration bugs.
