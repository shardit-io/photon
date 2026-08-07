# ADR 0012 — Every framework migration ships with a verified `down()`

- Status: Accepted (binding; enforced by lint + CI)
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)
- Cross-cuts every Photon package shipping migrations
  (`init/photon`, `init/settings`, `init/auth`, `init/commerce`,
  `init/seo`, `init/publication`, `init/marketplaces`, etc.)

## Context

Photon ships its schema as composer-package migrations
(`pkg/php/photon-foundation/photon/database/migrations`,
`init/settings/database/migrations`, etc.) loaded by host Laravel apps.
A migration with no `down()` — or a `down()` written but never executed
— is a one-way door. In a multi-package framework where individual
packages move independently, one-way doors compound: a failed install
of package X cannot be rolled back without manual SQL, blocking other
package upgrades.

## Decision

**Every Photon framework migration MUST ship with a working `down()`,
verified by automated tests. Lint + CI enforce this; merge is blocked
otherwise.**

### Authoring rules

- Every migration class implements both `up()` and `down()`.
- `down()` reverses `up()` to a state that is structurally identical
  to the pre-migration state (modulo data that was naturally produced
  while up).
- For data backfill migrations: `down()` must at minimum revert
  schema; data loss in `down()` is acceptable only when the migration
  itself was a one-way data transformation that **the user explicitly
  authored as such**, in which case the migration carries a
  `// @photon-migration: irreversible` marker and an explanation
  comment. Such migrations are rare and require ADR-level approval
  (a one-line addendum to this ADR).

### Lint rules

A custom phpstan/Pint rule:

1. Rejects any class extending `Illuminate\Database\Migrations\Migration`
   whose `down()` body is empty or only contains a comment, **unless**
   the file carries the `// @photon-migration: irreversible` marker
   AND the marker is justified in a doc-comment.
2. Rejects `Schema::drop()` in `up()` without a corresponding
   `Schema::create()` in `down()` (and vice versa) — quick structural
   check.

### CI enforcement (the binding part)

Every package's CI pipeline runs a **migration round-trip test**:

```
php artisan migrate --path=<package> --pretend=false
php artisan migrate:rollback --path=<package> --step=<count>
php artisan migrate --path=<package> --pretend=false
```

The test asserts:

- Both up and down complete without errors.
- The post-rollback schema fingerprint (table list + column list +
  index list, fingerprinted via `pg_dump --schema-only`) matches the
  pre-up fingerprint.
- The second up runs cleanly (idempotency under rollback).

A PR that adds or modifies a migration triggers this test for the
affected package(s). Failure blocks merge.

### `photon_events` and other event-store migrations

The event store table is no exception: ADR 0003 / Phase 2 ships
`photon_events` with a verified `down()`. Rolling back the event-store
migration in production is rare but the verified `down()` is what
makes test-environment rebuilds and CI matrix fan-outs cheap.

### Marker for irreversible migrations

```
/**
 * @photon-migration: irreversible
 * @reason  <one-paragraph justification, plus link to approving ADR addendum>
 */
```

Without the marker, lint fails. With the marker, CI's migration
round-trip test is skipped only for that migration and its absence is
flagged in code review.

## Consequences

- Slightly higher authoring cost for schema changes (have to actually
  write the inverse).
- Test environments and CI become much cheaper to rebuild from
  scratch.
- Production rollbacks during incident response are real, not
  theoretical.

## Alternatives considered

- **Best-effort `down()` without CI verification** — rejected:
  unverified `down()` is a lie that the team learns the hard way.
- **No `down()` at all; use blue-green schema swaps** — rejected:
  blue-green is the right tool for projection rebuilds (Phase 11),
  not for migration authoring hygiene.
