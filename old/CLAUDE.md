# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Repository Layout

This repo is a **stand** for the Photon framework, not the framework itself. Two parallel Next.js + Laravel + package-mirror trees live here:

- [demo/](demo/) — the live user-facing stand (Next on `:3100`, Laravel on `:8100`). This is where the user sees changes in the browser.
- [tests/](tests/) — the test harness mirror (contracts, state, Storybook, real-stack Playwright). Has its own [README](tests/README.md).
- [pkg/](pkg/) — the shared package workspace, **vendored in-repo** as part of this monorepo (one git tree; no nested `.git`). [demo/pkg/](demo/pkg/) and [tests/pkg/](tests/pkg/) are symlinks into it (`→ /home/user/ws/apps/photon/pkg`). All `@init/*` deps are `file:../pkg/...` references that resolve through those symlinks. (Historically `pkg` was a symlink to an external `~/rx/pkg`; it is now copied in and tracked here.)

Foundation packages used by both apps:
- `pkg/npm/photon-foundation/{photon,photon-nextjs,photon-base-kit}` — Photon runtime, Next adapter, base kit
- `pkg/npm/{auth,commerce,publication,seo,settings,ui,marketplaces}-foundation/*` — domain packages
- `pkg/php/photon-foundation/*` — Laravel side of the same packages

Read [demo/AI.md](demo/AI.md), [demo/PHOTON_BUSINESS.md](demo/PHOTON_BUSINESS.md), and [demo/laravel/CLAUDE.md](demo/laravel/CLAUDE.md) (Laravel Boost guidelines, full PHP/Laravel/Pint/Pest/Filament conventions) before doing non-trivial work.

## Architecture

Photon is a **package-first website editing framework**. The website itself is the canvas; admins unlock editing on the same surface (modes: `preview`, `content`, `builder`).

- **Laravel** ([demo/laravel/app/Photon/](demo/laravel/app/Photon/)) is a thin host that produces and persists manifest documents. Routes are mounted by composer packages, not the app — [demo/laravel/routes/web.php](demo/laravel/routes/web.php) is intentionally near-empty.
- **Next.js** ([demo/nextjs/src/application/](demo/nextjs/src/application/)) is a thin adapter for auth, backend IO, and runtime composition. The locale-aware route tree lives under [demo/nextjs/app/[locale]](demo/nextjs/app/[locale]).
- Domain features arrive as **separate npm/composer packages**, not core-app patches. Studio/admin UI must not leak into public runtime.
- Reusable components live in `site.settings.componentLibrary.items`; document placements use `photon.component-reference`. Builder interactions are action-first via `site.settings.interactions` slot bindings, not hardcoded auth/search behavior.

## Critical: package dist must be rebuilt and committed

`@init/photon`, `@init/photon-nextjs`, `@init/photon-base-kit`, and most foundation packages export **prebuilt `dist/*.js`** that the consumer Docker dev server loads. Source edits are invisible at runtime until you:

1. `pnpm build` inside the package directory (under `pkg/npm/...`, vendored in-repo).
2. Sync rebuilt **src AND dist** into BOTH mirrors: `demo/nextjs/node_modules/.pnpm/@init+<pkg>@file*` AND `tests/nextjs/node_modules/.pnpm/@init+<pkg>@file*` (hashes change with lockfile — find via `find <app>/node_modules/.pnpm -maxdepth 5 -type d -name '@init+<pkg>@file*'`).
3. Commit dist alongside src in the same commit.
4. If Turbopack serves stale chunks, `rm -rf demo/nextjs/.next` and restart `pnpm dev`.

Steps 1–2 are scripted: **`tests/nextjs/scripts/sync-photon-kit.sh <pkg>`** (or `pnpm sync:kit <pkg>` from `tests/nextjs`) builds the package and rsyncs src+dist into both mirrors. e.g. `pnpm sync:kit photon-nextjs` (add `--no-build` to sync only). You still do steps 3–4.

Forgetting `demo/nextjs/` is the common trap: contracts go green while the user's browser still shows the old bundle.

## Common Commands

Containers stay idle by default. Enter and start dev manually.

```bash
cd demo
docker compose up -d
make nextjs       # exec into next container
make laravel      # exec into laravel container
```

Inside the `next` container at `/workspace/nextjs`:

```bash
pnpm install              # also runs sync-photon-kits + sync-photon-public-assets
pnpm dev                  # http://localhost:3100
pnpm build
pnpm exec tsc --noEmit
pnpm lint                 # biome check
pnpm lint:fix
```

Inside the `laravel` container:

```bash
php artisan test --compact                                  # full Pest suite
php artisan test --compact --filter=TestName                # filtered
php artisan test --compact tests/Feature/ExampleTest.php    # by file
vendor/bin/pint --dirty --format agent                      # required after PHP edits
vendor/bin/phpstan analyse --memory-limit=2G
```

Test harness ([tests/nextjs/](tests/nextjs/)):

```bash
pnpm bootstrap:mirrors        # set up package + composer mirrors
pnpm test:fast                # contracts + state + storybook source
pnpm test:contracts           # only source contracts
pnpm test:state               # runtime/state regressions
pnpm test:acceptance          # fast + real-stack Playwright + Storybook visual + Laravel suite
pnpm e2e:real:up              # bring up real Laravel+Next+Postgres compose
pnpm e2e:real:run             # run real-stack Playwright
pnpm e2e:real:down            # tear down (also removes generated tokens)
pnpm laravel:test             # php artisan test inside the e2e laravel service
pnpm test:storybook:visual    # build storybook + browser visual matrix
```

Run real-stack tests with `E2E_DB_RESET_MODE=each` (default) for determinism. The wrapper writes `tests/.env.e2e.local` with a generated `E2E_TEST_ENDPOINT_TOKEN`; keep `.env.e2e.example` at `change-me`.

## Always run tests after edits

**Tests are mandatory, not optional. Docker is available — use it.** Skipping tests because "no docker on the host" is wrong: `cd demo && docker compose up -d` is the default workflow and the containers are already wired with symlinks into `/home/user/rx/pkg`.

After **any** edit that touches code (not just docs), run the suite matching the change. If a task description ends with "tests pass", `vendor/bin/phpstan` and `php artisan test --compact` are part of "done" — not a follow-up.

### Quick decision tree

| What you edited | Minimum suite to run | Where |
|---|---|---|
| PHP in `pkg/php/photon-foundation/photon/` (or any `pkg/php/*`) | pint + phpstan + `php artisan test --compact` | `demo/` laravel container |
| `.neon` / phpstan config | phpstan only (re-run after `composer update <pkg>` if you changed namespaces) | `demo/` laravel container |
| TS/TSX in `pkg/npm/*` | `pnpm build` in the package, sync dist to both mirrors, then `pnpm test:fast` | `tests/nextjs/` (host) |
| Laravel `demo/laravel/app/**` | `php artisan test --compact` | `demo/` laravel container |
| Next.js `demo/nextjs/**` | `pnpm exec tsc --noEmit` + `pnpm lint` | `demo/` next container |
| Cross-cutting / unsure | `pnpm test:fast` + Laravel `php artisan test --compact` + `vendor/bin/phpstan` | both containers |

### How to run (concrete commands)

PHP side, from any cwd on host:

```bash
cd /home/user/ws/apps/photon/demo

# 1. Format (must be clean before commit per project convention)
docker compose exec -T laravel bash -c "vendor/bin/pint --dirty --format agent"

# 2. Static analysis — REQUIRED after any pkg/php edit
docker compose exec -T laravel bash -c "vendor/bin/phpstan analyse --memory-limit=2G --no-progress"

# 3. Pest — REQUIRED. demo Pest covers integration with the framework.
docker compose exec -T laravel bash -c "php artisan test --compact"

# 3a. Filter for fast feedback while iterating
docker compose exec -T laravel bash -c "php artisan test --compact --filter=BulkActionDispatcherTest"
```

TS side, from `tests/nextjs/` on host (no container needed for `test:fast`):

```bash
cd /home/user/ws/apps/photon/tests/nextjs
pnpm test:fast          # contracts + state + storybook source — ~90s
pnpm test:contracts     # contracts only
pnpm laravel:test       # full Pest suite under e2e compose — slow, canonical for CI parity
```

If you edited a kit, mirror, or `dist/`:

```bash
# Inside the package dir under /home/user/rx/pkg/npm/...
pnpm build

# Then sync dist into both consumers (paths change per pnpm-lock hash)
find /home/user/ws/apps/photon/demo/nextjs/node_modules/.pnpm  -maxdepth 5 -type d -name '@init+<pkg>@file*'
find /home/user/ws/apps/photon/tests/nextjs/node_modules/.pnpm -maxdepth 5 -type d -name '@init+<pkg>@file*'
# rsync dist/ into each match's node_modules/@init/<pkg>/dist/
```

### Gotchas (real bugs found by following this checklist)

- **Composer autoload caches package metadata.** If you change a package's `composer.json` `autoload` section (new psr-4 namespace, etc.), the consumer's `vendor/composer/autoload_psr4.php` won't see it until you `docker compose exec -T laravel bash -c "cd /var/www && composer update <init/pkg> --no-interaction"`. `dump-autoload` alone is not enough — it reads from `installed.json` (cached).
- **`tags: phpstan.rules.rule` only for true rules.** A class registered under that tag MUST implement `PHPStan\Rules\Rule`. Service-collector helpers (e.g. AST inspectors used BY rules) stay tagless. Adding the tag to a non-rule crashes phpstan immediately — so phpstan failures right after `.neon` edits are usually this.
- **Framework Pest expects pgsql for new migrations.** `pkg/php/photon-foundation/photon/tests/` defaults to sqlite, but recent migrations use `dropForeign` by name which sqlite can't compile. Pass `PHOTON_TEST_DB_CONNECTION=pgsql` (host `postgres_test`) when running the framework's standalone Pest. Demo Pest (`php artisan test` from `/var/www`) already uses pgsql.
- **Pre-existing failures must be confirmed against baseline.** Before declaring a regression "yours", `git stash && rerun` (or check a recent CI run) — there are known-broken tests in the harness (`yjs` module missing post-`7dc4ae4`, taxonomy seeder ordering in `DefaultAuroraProfileSeederTest`, sha256 snapshot drift in `coverage-matrix.contract.test.ts`).
- **Run pint inside the right repo.** `vendor/bin/pint --dirty` checks the laravel app's git tree only. Edits in `pkg/php/...` are a separate git repo — format them via the corresponding package, not from `demo/laravel/`.

## Validation checklist

Before declaring a task done:

- `http://localhost:3100` responds and the visible bundle reflects your change (not just the contract suite)
- `http://localhost:8100/api/photon/v1/documents/home` responds
- `pnpm exec tsc --noEmit` passes; `pnpm build` passes if package code changed
- After package edits: dist rebuilt, mirrors synced for **both** `demo/nextjs` and `tests/nextjs`, dist committed
- For PHP edits: `vendor/bin/pint --dirty --format agent` ran; **`vendor/bin/phpstan analyse` passes; `php artisan test --compact` passes** (no skipped suites without explanation)
- Anonymous header and admin header validated in their correct auth states (don't compare blindly)

## Code organization rules (from AI.md)

- One component per file. Split large files into hooks/helpers/presentational components rather than growing god components/modules.
- Foundation logic lives in packages, not in app-only files. Keep `nextjs` and `laravel` as thin adapters.
- Builder DnD uses `dnd-kit`. Notifications use `shadcn/sonner` (no inline status banners).
- Public runtime must not import studio/admin UI. Core trigger execution must stay generic — no auth/search-specific state.
- Visual language is rounded/soft/dark-glass. Don't introduce square/harsh cards or engineering jargon ("adapter", "shell", "wiring") into product surfaces.

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

`graphify-out/graph.json` is a COMBINED graph: the stand tree PLUS the npm/php
package workspace now vendored in-repo at `./pkg`. It is built by
`./graphify-reindex.sh` in a single `graphify update .` pass over the whole
monorepo — pkg is a real subtree now, so no separate package pass or merge is
needed (the demo/pkg & tests/pkg symlinks are not followed, so pkg is indexed
once). `.graphifyignore` files keep vendor/, node_modules/ and .pnpm-store/ out.

Rules:
- For codebase questions, first run `graphify query "<question>"` when graphify-out/graph.json exists. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- To refresh the graph after code changes, run **`./graphify-reindex.sh`** (AST-only, no API cost). Do NOT run bare `graphify update .` — it rebuilds the repo ALONE and clobbers the merged package nodes. The reindex preserves human community names across rebuilds with no token cost.
- Community names (e.g. "Versioned State Design") come from `./graphify-label.sh`, which uses the local Claude CLI (no API key). Run it only when new clusters show up as "Community N"; otherwise reindex carries existing names forward automatically.
