# CLAUDE.md

Guidance for Claude Code in this workspace. **This file is an index, not the rulebook** — it
carries only what every session needs, plus pointers to the rest. The detail is not optional
just because it is one hop away.

## ⛔ Before you design, write, or review ANY code

**Load `Skill(engineering-rules)` first.** It is the binding lead-agent contract: the 9-step
pipeline, definition of done, production-grade-by-default, the no-mocks law, IoC/extension
boundaries, and the live-proof gate — with the Good/Bad code examples that make those rules
actually work. Summaries of it do not work; that is why it is a skill and not three bullets.

**Passing work to a subagent? Tell it to load the skill too — every time.** This file reaches
general-purpose and custom subagents (not `Explore`/`Plan`), but the *body* of a skill loaded here
does not, and **the hooks do not fire on a subagent's own tool calls** — its `Write` is ungated.
The prompt you write is the only channel you can count on. A subagent writing code without the
rules is the most common way bad code enters a repo.

Three things from it that are never negotiable, restated here so they cannot be missed:

- **Live proof обязателен.** Ты не можешь остановиться пока live proof не получен. Отговорки не
  принимаются. Любая ошибка должна быть исправлена корректным способом перед тем как ты
  остановишься. Green tests are **not** proof for anything user-visible.
- **No mock, fake, or hardcoded stand-in in a real (non-test) code path** — ever. An unbuilt
  dependency degrades to an honest capability (a real lead capture), never a fabricated success.
- **Never silently shrink scope.** Large requests get decomposed and finished in full.

## What this workspace is

Photon is a package-first website-building framework / headless CMS whose defining idea is that
**the live website itself is the editing canvas**. A visitor sees a normal site; an authenticated
admin unlocks editing on that same surface through three modes — `preview`, `content` (inline
field editing) and `builder` (structural editing with a block palette, inspector and drag-and-drop)
— instead of a detached admin clone. The backend produces and persists **manifest documents** (a
flat, versionable `{module, component/type, data}` contract); the frontend renders and edits them.
Content versioning via event sourcing is the core product value, not an implementation detail.
Domain features (commerce, publication, SEO, media, auth) arrive as **self-registering packages**,
never as core-app patches.

**This repo holds two implementations of that product.** They are peers, not old-and-dead vs
new-and-true: `old/` is the only behavioural reference for anything `new/` has not ported yet.

| Path | What it is |
|---|---|
| `old/` | The PHP/Laravel + Next.js implementation. Single-tenant, Filament admin, a hand-rolled PHP ES engine. `old/demo/` is the running stand, `old/pkg/{npm,php}/` the ~30 vendored packages it composes. Read [old/CLAUDE.md](old/CLAUDE.md) when working here. |
| `new/` | The Kotlin/Spring Boot 4.1 rewrite. DB-per-tenant, host-based tenant resolution, own Postgres event-sourcing engine, compile-on-publish immutable delivery artifacts, Next.js studio. `new/kotlin/` (backend, 12 platform + 9 domain modules), `new/frontend/` (pnpm workspace), `new/e2e/`. Read [new/RUN.md](new/RUN.md). |
| [FEATURE_GAP_ANALYSIS.md](FEATURE_GAP_ANALYSIS.md) | What `new/` deliberately dropped vs `old/` (commerce, marketplaces, Filament, Sanctum) and which P0 gaps are still open. Normative about scope — not a to-do list. |
| [doc/](doc/INDEX.md) | The repo-wide governance layer: flow registry, decision ledger, precedence, verifier. Map: [doc/INDEX.md](doc/INDEX.md); precedence: [doc/SOURCE_OF_TRUTH.md](doc/SOURCE_OF_TRUTH.md). |

**Agent-facing material lives at the root and nowhere else.** One `.claude/`, one `doc/`. The
per-side doc trees (`old/docs/`, `new/docs/`, `new/kotlin/docs/`) keep their own content and are
**indexed** from `doc/INDEX.md`, never copied upward.

## Traps that cost whole sessions

Each of these is already written down somewhere because it burned someone. Add to this list only
what is non-obvious, unrecoverable by guessing, and has actually cost real time.

- **Where commands run is inverted between the two sides.** In `old/`, `php`/`pnpm`/`composer`
  exist only inside containers — run them on the host and you get failures that look like
  application bugs (`cd old/demo && make laravel` / `make nextjs`, or `docker compose exec -T`).
  In `new/`, the backend (`./gradlew bootRun`) and frontend (`pnpm --filter web dev`) run **on the
  host**; only Postgres/Redis/MinIO/Keycloak are containers.

- **`git status` at the root is NOT the whole truth.** `new/kotlin` and `new/frontend` are gitlinks
  (mode `160000`) with **no `.gitmodules`** — they are separate repos. All backend and frontend
  source is invisible to the root repo's `git status`/`git log`; the root tracks only `new/RUN.md`,
  `run.sh`, `docs/`, `e2e/` and `.run-logs/`. Commit inside the nested repo for those changes.

- **Prebuilt `dist/` is what actually runs, on both sides.** `old/`: a src edit in `old/pkg/npm/*`
  is invisible until `pnpm build` **plus** an rsync into *both* `demo/nextjs` and `tests/nextjs`
  `.pnpm` mirrors — use `cd old/tests/nextjs && pnpm sync:kit <pkg>`. Forgetting `demo/nextjs` is
  the classic failure: contracts go green while the browser serves the old bundle. `new/`: run
  `pnpm -r build` before `pnpm --filter web dev`, because `apps/web` resolves `@init/*` through
  their built `dist/`. Commit `dist/` with `src/`.

- **In `new/`, always go through the bound domain.** Tenancy resolves from the `Host` header, so
  `http://localhost:3000` (or pointing the backend base at `localhost`) fails **closed with a 404**
  that looks like a missing page. Use `http://photon.ln:3000`. The seed also binds `localhost` as a
  sandbox fallback, which makes this intermittent rather than obvious.

- **`GET /actuator/health` returns 503 in `new/` by design** — under tenancy no tenant is bound on
  the health-check thread, so the `db` indicator fails. Poll `/actuator/health/liveness` instead.
  (`new/RUN.md` line 90 lists the bare `/actuator/health` without this caveat.)

- **Without `KEYCLOAK=1` the whole write path silently no-ops.** No issuer property is set, so the
  login facade returns 503 and no JWT decoder is wired. Anonymous reads still serve perfectly — so
  a studio/authz change looks fine while nothing authenticated was ever exercised.

- **`./run.sh --fresh` runs `docker compose down -v`** — it wipes the DB, Redis and MinIO volumes
  and re-seeds. The stack comes back looking freshly installed, which reads as data loss.

- **Grafana and the Next dev server both want `:3000`.** If you start the observability profile
  alongside the frontend, remap one — otherwise the site "won't start" for no visible reason.

- **A red test in `old/` may not be yours.** Known-broken baseline: a missing `yjs` module, taxonomy
  seeder ordering in `DefaultAuroraProfileSeederTest`, sha256 drift in
  `coverage-matrix.contract.test.ts`. `git stash && re-run` before you claim you broke it — and say
  which of the two it was.

- **Changing a `composer.json` `autoload` block needs `composer update <init/pkg>`** inside the
  laravel container. `dump-autoload` alone reads cached `installed.json` and your change silently
  does nothing.

- **Several docs in `new/` are confidently stale** — `new/kotlin/modules/README.md` claims no domain
  modules exist and tells you to use Axon; `new/kotlin/README.md` advertises a JobRunr dashboard.
  Axon was removed 2026-07-04 and JobRunr is not in the stack. Trust `settings.gradle.kts` and
  `new/kotlin/docs/architecture/STACK.md`. Full list: [doc/INDEX.md](doc/INDEX.md#known-drift-in-the-trees-this-file-indexes).

## Surfaces

Two checks, always: one at the API origin, one at the edge. "The container serves" ≠ "a browser can
reach it", and in `new/` a wrong `Host` header is a 404, not a connection error.

**`new/`** — `cd new && ./run.sh` boots everything (`--fresh`, `--no-frontend`, `--no-seed`,
`--detach`, `--proxy`, `--wildcard`, `--check`, `--browser-check`; `KEYCLOAK=1` / `TEMPORAL=1`).

```sh
curl -H 'Host: photon.ln' 'http://localhost:8080/api/photon/v1/delivery/pages/resolve?path=/'  # origin
curl -sI http://photon.ln:3000                                                                 # edge
curl -s  http://localhost:8080/actuator/health/liveness                                        # NOT /actuator/health
```

| Surface | Where |
|---|---|
| Public site (Next) | `http://photon.ln:3000` |
| Studio | `http://studio.photon.ln:3000` → `/[locale]/photon-admin` (needs a Keycloak user with a `tenant` claim; dev creds `dev-admin` / `admin`) |
| Backend API + actuator | `http://localhost:8080` (`api.photon.ln` under `--proxy`) |
| Keycloak (`KEYCLOAK=1`) | `http://localhost:8081` — realm `photon`, client `photon-web` |
| MinIO console | `http://localhost:9001` · Temporal UI `:8233` · Jaeger `:16686` · Prometheus `:9090` |

**`old/`** — containers stay idle by default; start dev inside them by hand.

```sh
cd old/demo && docker compose up -d && make nextjs   # then `pnpm dev` inside
curl -s http://localhost:8100/api/photon/v1/documents/home   # origin (Laravel)
curl -sI http://localhost:3100                               # edge (Next)
```

## Where to go next

| When you are… | Read |
|---|---|
| designing / writing / reviewing code | **`Skill(engineering-rules)`** — mandatory |
| about to explore code to learn how a feature works | **[doc/flows/INDEX.md](doc/flows/INDEX.md) first** — the registry of flows already worked out; re-deriving one costs 80–200k tokens. `Skill(flow-grounding)` for the look-up-then-write-back protocol |
| looking for where something lives in `old/` | `graphify query` against `old/graphify-out/graph.json` before grepping (`old/.claude/settings.json` hooks will insist). Refresh only via `old/graphify-reindex.sh` — a bare `graphify update .` clobbers merged package nodes |
| looking for where something lives in `new/` | [new/kotlin/docs/reference/README.md](new/kotlin/docs/reference/README.md) — index first, then the one reference file you need |
| booting a stack, running tests/lint | [new/RUN.md](new/RUN.md) · [old/CLAUDE.md](old/CLAUDE.md) · the gate commands in `Skill(engineering-rules)` §1 step 9 |
| verifying a user-visible change | `/live-check <surfaces>` — fresh-context browser reviewer, looped until approved. `new/` also has `./run.sh --browser-check` |
| planning an expansion or refactor | `/max-plan <topic>` — maximal plan + blunt 🔴 fix-or-keep points |
| about to change something that looks wrong | [doc/decisions/INDEX.md](doc/decisions/INDEX.md), **then** the per-side ledger for the side you are on |
| docs disagree, or "is this file a live contract?" | [doc/SOURCE_OF_TRUTH.md](doc/SOURCE_OF_TRUTH.md) |
| unsure which doc answers your question at all | [doc/INDEX.md](doc/INDEX.md) |

Follow the nested doc when working inside that tree; it outranks this file on its own subject.

## Source of truth, in short

Business intent and recorded decisions outrank the contracts; the contracts outrank the
descriptive layer; code and tests are evidence, never the spec. **The ordering itself is stated
once**, in [`doc/SOURCE_OF_TRUTH.md`](doc/SOURCE_OF_TRUTH.md). Reproducing the rungs here is how
this file and that one drift apart — open it.

Record controversial decisions in [`doc/decisions/`](doc/decisions/INDEX.md) — one file per
decision, `§`-numbered, append-only. Check it before any large refactor.

**Never cite a bare `D-00x` or `UC-00x`.** `old/docs/` and `new/docs/` number independently and
collide: `D-001` is "aggregate boundaries and the non-ES perimeter" in `old/`, and "multi-tenant
DB-per-tenant" in `new/`. Always say which side.

## How this documentation layer is organised

- **This file** — always loaded. Index + traps only. Anything that is not needed by nearly every
  session belongs in a linked doc.
- **`.claude/`** — the ONE agent-tooling directory: skills, subagents, commands, hooks, settings.
  Auto-discovery is scoped to the session's cwd. **`old/.claude/` still exists with its own
  graphify hooks**, so an `old/`-cwd session gets those instead of the skill gates — a known gap,
  recorded in [doc/decisions/§1](doc/decisions/1-adopt-shared-engineering-governance.md).
- **`doc/`** — repo-wide governance, split by *kind*: `decisions/` is normative; `flows/` is the
  registry of ordered call chains (descriptive, anchor-verified); `traceability/` holds the
  verifier; `invariants/`, `usecases/` and `plans/` hold templates until there is a repo-wide
  instance. Per-side content stays per-side. Map: [doc/INDEX.md](doc/INDEX.md).
- Skill descriptions are injected automatically, so this file does not list them.
