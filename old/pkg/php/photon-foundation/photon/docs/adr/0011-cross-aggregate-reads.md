# ADR 0011 — Cross-aggregate read default: JOIN-first, denormalize when hot-path

- Status: Accepted
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

Many queries span multiple aggregates: "publications by author with
status=published", "items in release X", workspace dashboards. Two
patterns are available:

- **JOIN in the query handler** — Eloquent relationships between
  projection tables. Cheap, obvious, easy to debug.
- **Denormalized projection** — a dedicated table that aggregates
  fields from multiple aggregates via a composed projector. Faster on
  hot paths, more code to maintain (every contributing event must
  update the denormalized row).

## Decision

**Default to JOIN. Promote a query to a denormalized projection only
when one of the following is true:**

1. The query is on a **hot path** (homepage, dashboard, public
   listing) measured by request rate or p95 latency budget.
2. The query latency exceeds the budget for that endpoint and adding
   indexes on JOINed tables does not close the gap.
3. The query body grows to **4+ JOINs**, making the SQL hard to
   reason about and brittle to schema changes.
4. The query needs aggregate fields whose **change cadence is
   independent** (e.g. one aggregate updates often, another rarely)
   and reading both via JOIN forces unnecessary cache invalidation.

### Promoting a query to a denormalized projection

When promotion happens, the new projection MUST:

- Be implemented as a Photon projector that subscribes to events from
  every contributing aggregate.
- Provide helpers for "given this event, which denormalized rows
  change" so backfill / blue-green rebuild (Phase 11) is mechanical.
- Be backfillable from the event log alone — no cross-table-only
  shortcuts.
- Have a Pest test that asserts JOIN-result == denormalized-result on
  a fixture set, so the two stay observably equivalent.

### Read-your-writes

- For both JOIN and denormalized reads, read-your-writes is provided
  via the standard projection sync barrier (Phase 14 async projections).
- Cross-aggregate reads do not get a special path.

## Consequences

- New read paths start cheap and small. Performance work is justified
  by data, not anticipation.
- Denormalized projections are accepted as a long-term cost — once
  introduced, they pay maintenance overhead forever.

## Alternatives considered

- **Denormalize-first** — rejected: too much speculative work; many
  read paths are cold and a JOIN suffices for years.
- **CQRS with a separate read store (Elasticsearch / OpenSearch) by
  default** — rejected: out of scope for v1; revisit after the event
  store and projector framework are stable.
