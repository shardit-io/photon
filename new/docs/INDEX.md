# new/ Documentation Index

Everything a session needs to find inside `new/`. This file is the single entry point;
sub-indexes in `docs/` and `kotlin/docs/` carry per-entry summaries.

## Start here

| You are about to… | Read |
|---|---|
| boot the stack, run tests, reach surfaces | [`RUN.md`](../RUN.md) |
| understand the locked technology stack | [`kotlin/docs/architecture/STACK.md`](../kotlin/docs/architecture/STACK.md) — **source of truth**, supersedes V2_ARCHITECTURE.md §3 |
| read the full architecture (bounded contexts, decisions, phases) | [`kotlin/docs/architecture/V2_ARCHITECTURE.md`](../kotlin/docs/architecture/V2_ARCHITECTURE.md) (Russian, 31 §§) |
| find how a specific subsystem works (current state) | [`kotlin/docs/reference/README.md`](../kotlin/docs/reference/README.md) — 11 subsystem references |
| trace an end-to-end flow | [`docs/flows/Index.md`](docs/flows/Index.md) |
| check a binding architectural decision | [`docs/decisions/Index.md`](docs/decisions/Index.md) |
| verify a desired user-visible outcome | [`docs/usecases/Index.md`](docs/usecases/Index.md) |
| understand what was deliberately dropped vs old/ | root [`FEATURE_GAP_ANALYSIS.md`](../../FEATURE_GAP_ANALYSIS.md) |
| find known capability gaps (P0/P1) | [`kotlin/docs/SMART_GAPS.md`](../kotlin/docs/SMART_GAPS.md) |
| understand the non-regression build contract | [`kotlin/docs/architecture/V2_BUILD_BLUEPRINT.md`](../kotlin/docs/architecture/V2_BUILD_BLUEPRINT.md) |

## The tree

### `docs/` — normative + descriptive (per-side)

| Path | Kind | Description |
|---|---|---|
| `docs/decisions/` | normative | 4 binding ADRs (D-001 through D-004): DB-per-tenant, host-based resolution, compile-on-publish, ES engine schema |
| `docs/usecases/` | normative | 5 usecases (UC-001 through UC-005): tenant resolution & public delivery, site profile release publish, service & host auth, multitenant provisioning, media S3 presigning |
| `docs/flows/` | descriptive | 5 flow docs (FL-001 through FL-005): tenant provisioning, delivery page resolve, publish artifact compile, command gateway authz, ES append & subscription projector |

All five flow docs are **`inherited`** in the repo-level [`doc/flows/INDEX.md`](../../doc/flows/INDEX.md) — they lack verified anchor blocks.

### `kotlin/docs/` — reference + architecture

| Path | Kind | Description |
|---|---|---|
| `kotlin/docs/reference/` | descriptive | 11 subsystem references — **best entry point for new/ code** |
| `kotlin/docs/architecture/STACK.md` | normative | Locked technology stack (2026-07-04), supersedes V2_ARCHITECTURE.md §3 |
| `kotlin/docs/architecture/V2_ARCHITECTURE.md` | normative | Full architecture document (Russian, 601 KB, 31 §§, 🔴-marked blocking items) |
| `kotlin/docs/architecture/V2_BUILD_BLUEPRINT.md` | normative | 47-item non-regression build contract |
| `kotlin/docs/architecture/TENANCY_SDK.md` | normative | Multitenant SDK charter |
| `kotlin/docs/architecture/module-manifest.json` | working | Machine-readable module/build map |
| `kotlin/docs/infra/` | descriptive | Infra overview + collab sidecar docs |
| `kotlin/docs/SMART_GAPS.md` | working | Prioritized capability gaps (P0/P1 + excluded) |

## Host Resolution & Multi-tenancy (critical rule)

Tenancy is resolved from the HTTP `Host` header (e.g. `photon.ln:3000`). **Never visit
via plain `localhost` if tenant context is required** — unbound hosts fail closed with
404. Use `http://photon.ln:3000` or set `X-Forwarded-Host: photon.ln`.

Backend health: use `/actuator/health/liveness` — bare `/actuator/health` returns 503
because no tenant is bound on the health-check thread.

## Sub-repositories

`new/kotlin` and `new/frontend` are separate git repos tracked as gitlinks (mode `160000`,
no `.gitmodules`). Commit backend/frontend changes inside their respective sub-repo trees.
The root repo's `git status`/`git log` only tracks `RUN.md`, `run.sh`, `docs/`,
`e2e/`, and `.run-logs/`.
