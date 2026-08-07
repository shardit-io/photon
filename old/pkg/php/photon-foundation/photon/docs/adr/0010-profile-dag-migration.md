# ADR 0010 — Profile DAG migration strategy

- Status: Implemented for v1 runtime (strategy accepted 2026-05-03; runtime cutover finalized 2026-06-07)
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

Photon's existing Profile feature is a directed-acyclic graph of
revisions and branches stored in dedicated tables
(`photon_profile_revisions`, branch / audit tables). This data is real
production data, not throwaway. Three options exist for moving it into
the event-sourced world:

1. **Full migrate** — replay legacy rows into `photon_events` as
   normal events.
2. **Leave legacy, displace gradually** — keep the legacy DAG
   read/write as today; gradually port new features to ES; eventually
   delete.
3. **Wrap in event-sourced facade** — keep legacy storage as the
   write target, surface an ES-shaped read/audit facade.

## Decision

**Choose option 1 with a quarantine namespace: full migration into
`photon_events` via dedicated `*LegacyImported` event types.**

### Mechanism

- Phase 12.5 ports legacy DAG rows into the event log:
  - Each `photon_profile_revisions` row → `ProfileSnapshotImported`.
  - Branch rows (grouped by `release_id`) → `ProfileBranchImported`.
  - Audit log rows → `ProfileAuditImported`.
- Concrete import events extend `LegacyDataImportedEvent` and carry
  `metadata.legacy_source`, `metadata.imported_at`,
  `metadata.original_record_id`, and `metadata.is_legacy: true`.
- Imported events **bypass upcasters** and are written with the
  current `schema_version` at import time.
- Imported events **do not increment** the user-meaningful aggregate
  version (ADR 0008 internal/legacy bypass).
- Legacy tables are kept **read-only** during the transition (a
  database trigger or model-level guard rejects writes).
- Runtime workspace/profile surfaces do not read legacy profile storage:
  `WebsiteProfileManager` resolves active workspaces, dashboard payloads,
  profile lists, history, revisions, and branches from `ProfileView`,
  `ProfileRevisionView`, and `ProfileBranchProjectionReader` only.
- `WebsiteProfile`, `WebsiteProfileRevision`, direct `photon_profiles` /
  `photon_profile_revisions` reads, and imported-branch event readers are
  confined to import/rebuild/audit tooling.
- `profile:import-legacy --audit-and-swap --json` is the only approved bridge
  from legacy DAG rows to event-sourced Profile projections. After the live
  target flips to `event_sourced`, legacy import commands refuse before reading
  source tables. Fresh event-sourced installs that already have Profile
  projections and no legacy `photon_profiles` / `photon_profile_revisions` rows
  also refuse before branch-table scanning, because `photon_profile_branches`
  is the v1 branch projection table after cutover.

### Why option 1

- Single source of truth for audit / time-travel queries — ops doesn't
  need to learn two systems.
- AC `ac-8` requires phpstan to find zero direct `->save()` calls in
  app/ outside projector base classes; that AC is unreachable while
  legacy write-paths still exist.
- Migration is one-time pain; gradual displacement (option 2) is
  permanent dual-bookkeeping.

### Why not option 2 (leave legacy)

- Permanent duplication of business logic between legacy and ES.
- Audit surfacing has to JOIN two storage systems.
- Phpstan rule against direct DB writes cannot be enforced.

### Why not option 3 (wrap)

- Doesn't deliver event-sourcing benefits (replay, time-travel,
  correction) — it's a façade only.
- Still has the dual-bookkeeping problem if writes go to legacy
  tables.

### Final regression

- Phase 12.8 disables every legacy runtime fallback path. Regression coverage
  asserts that legacy-only `photon_profiles` / `photon_profile_revisions` rows
  do not appear in workspace/dashboard/profile-list payloads, while an imported
  profile works end-to-end after `--audit-and-swap` even if legacy rows drift.
- Model/runtime barriers reject direct writes to `WebsiteProfile`,
  `WebsiteProfileRevision`, and `WebsiteProfileBranch` outside sanctioned
  projector/import boundaries.
- Legacy tables can be archived / dropped after one production release passes
  without write attempts and after operators no longer need import/audit replay.

## Consequences

- Phase 12 carries the heaviest migration risk in v1.
- `is_legacy` is a permanent metadata flag — even after the
  legacy tables are dropped, replay must still recognize and bypass
  upcasters for these events.
- Any new feature shipped after this ADR cannot touch the legacy
  tables directly.

## Alternatives considered

See options 2 and 3 above; both rejected with reasoning.
