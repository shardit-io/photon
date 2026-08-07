# ADR 0002 — Single-tenant in v1, `stancl/tenancy` deferred to v2

- Status: Accepted
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

Photon could be shipped from day one with multi-tenancy, but baking
`tenant_id` into every event, projection, command, and lint rule before
proving the event-sourced core works has a high cost and a high blast
radius. Multi-tenancy demands cross-tenant test suites, tenant-scoped
queues, tenant-aware Temporal namespaces, and isolation review on every
new feature.

## Decision

**v1 is single-tenant per Laravel install.** Concretely:

- **No `tenant_id` columns** in any v1 migration (`photon_events`,
  projections, snapshots, releases).
- **No `tenant_id` field on events or commands.** Metadata schema
  (ADR 0007) does not reserve a slot for it.
- **No tenant-aware lint rules** in v1.
- **No cross-tenant test suite** in v1.
- Cross-tenant releases are out of scope.

**v2 will add multi-tenancy via `stancl/tenancy` with schema-per-tenant**
(each tenant = a Postgres schema; isolation enforced at the database
level). This forward-note is binding — v1 code MUST NOT introduce
shortcuts that prevent schema-per-tenant from working later
(e.g. global cross-schema joins, hardcoded schema names in SQL).

## Forward-compatibility constraints (v1 must respect)

- Use Eloquent / query builder; do not write raw SQL that hardcodes the
  schema name.
- Do not store schema-qualified identifiers in events.
- Keep PHP code free of "current tenant" lookups — there is no such
  concept in v1.

## Consequences

- v1 ships faster and is easier to reason about.
- v2 migration path is well-defined: introduce `stancl/tenancy`, copy
  v1 schema into a per-tenant template, run replay per tenant.
- Anyone proposing `tenant_id` in v1 must amend this ADR first.

## Alternatives considered

- **Multi-tenant from day one with `tenant_id` everywhere** — rejected:
  premature, high cost, no proven need.
- **Separate Laravel install per tenant indefinitely** — rejected:
  doesn't scale operationally past a handful of tenants.
