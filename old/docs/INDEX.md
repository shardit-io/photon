# old/ Documentation Index

Everything a session needs to find inside `old/docs/`. This file is the single entry point;
each subdirectory has its own `Index.md` with per-entry summaries.

## Start here

| You are about to… | Read |
|---|---|
| understand what the product is | [`demo/PHOTON_BUSINESS.md`](../demo/PHOTON_BUSINESS.md) |
| find where code lives (bounded contexts) | [`.agents/context/AI_INDEX.md`](../.agents/context/AI_INDEX.md) |
| learn why something works the way it does (intentional decisions) | [`.agents/context/THATS_THE_WAY_IT_SHOULD_BE.md`](../.agents/context/THATS_THE_WAY_IT_SHOULD_BE.md) |
| trace an end-to-end flow | [`flows/Index.md`](flows/Index.md) |
| check a binding architectural decision | [`decisions/Index.md`](decisions/Index.md) |
| verify a desired user-visible outcome | [`usecases/Index.md`](usecases/Index.md) |
| boot the stack, run tests, lint | [`../CLAUDE.md`](../CLAUDE.md) |

## The tree

| Path | Kind | Description |
|---|---|---|
| `decisions/` | normative | 5 binding ADRs (D-001 through D-005) — aggregate boundaries, editing canvas, profile pages ES reconcile, single-tenant, staged media |
| `usecases/` | normative | 6 usecases (UC-001 through UC-006) — public page rendering, inline content editing, builder, draft/publish lifecycle, staged media, package interaction surfaces |
| `flows/` | descriptive | 5 flow docs (FL-001 through FL-005) — manifest generation, Next.js runtime & studio, document draft save/publish, profile snapshot & shadow sync, media staging & association |
| `cookbook/` | descriptive | How-to recipes: cross-aggregate reads, Filament plugin audit, legacy data import, schema evolution day-one, versioned events v2 |
| `runbook/` | descriptive | Performance budget merge gate, schema evolution runbook |
| `observability/` | proof | Rebuild-lag alerts (Prometheus) and dashboard (Grafana) |
| `architecture/` | historical | Audit evidence — point-in-time findings, re-verify before citing |

## Status of flow docs

All five flow docs (`FL-001` through `FL-005`) are **`inherited`** in the repo-level
[`doc/flows/INDEX.md`](../../doc/flows/INDEX.md): they pin code with `file://` links and
prose, not with the anchored format the verifier checks. They are genuinely useful but
nothing detects when they go stale. When you touch one of these flows, upgrade it to
`mapped` by filling the template at `doc/flows/_TEMPLATE.md` and adding the anchor block.

## Known drift

- `demo/pkg` and `tests/pkg` symlinks point to `/home/user/ws/apps/photon/pkg` (missing);
  the real package workspace is at `old/pkg/`. The compose files bind-mount the same
  stale default.
- `demo/AI.md` previously referenced `MANUAL.md` — no such file exists; fixed 2026-08-07.
