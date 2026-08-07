# Photon Test Stand

This workspace is the test harness for the real Laravel, Next.js, and package
mirror flow. Dependencies are intentionally bootstrapped by package managers or
compose; do not commit `laravel/vendor` or `node_modules` snapshots.

## Fast Validation

```bash
cd tests/nextjs
pnpm bootstrap:mirrors
pnpm test:fast
```

The fast suite runs source contracts, the auditable API/package coverage matrix,
state regression tests, and the Storybook source/config guard. Browser-rendered
Storybook visual checks are part of acceptance because they build and launch the
Storybook bundle.

## Test Layout

- `nextjs/contracts` keeps source and package contracts that run in the fast
  suite.
- `nextjs/tests-state` keeps non-browser runtime/state regressions.
- `nextjs/tests-storybook` and `nextjs/tests-storybook-visual` keep Storybook
  source and browser visual checks.
- `nextjs/tests` keeps local Playwright coverage grouped by domain:
  `i18n`, `presets`, and `workspace`.
- `nextjs/tests-real` keeps composed Laravel + Next.js Playwright coverage
  grouped by product surface: `admin`, `auth`, `backend`, `editor`, `presets`,
  `profile`, `runtime`, and `workspace`. Shared real-stack fixtures stay in
  `nextjs/tests-real/support`.

When running the Next.js contracts directly in Docker instead of through compose,
mount this repository root at `/workspace-root:ro` or set `PROJECT_ROOT` /
`WORKSPACE_ROOT` to that root. The branding regression contract intentionally
fails without access to both `demo/nextjs` and `demo/laravel`, because old
branding in demo source is a regression.

## Coverage Gap Analysis

This audit records what the test stand protects, where it intentionally uses
contracts instead of browsers, and which gaps remain explicit.

Covered surfaces:

- Source contracts cover Next.js route/page ownership, Laravel route manifests,
  package manifests, generated kit artifacts, backend proxy removal, auth
  provider wiring, workspace transforms, localization, public runtime security,
  package graph boundaries, and E2E stack defaults.
- State tests cover Photon runtime store behavior and workspace regressions
  without launching a browser.
- Real-stack Playwright tests cover Laravel API + database + Next.js SSR flows:
  auth credentials, profile workflows, profile SSR/security, public runtime
  payloads and request budgets, uploads, search, admin routing, mode switching,
  settings, stale workspace selection, and inline editing.
- Laravel feature/unit tests cover package route mounting, Photon documents,
  localized pages, profile workspace APIs, package wiring, workspace-aware
  backend behavior, public profile security, commerce catalog search, database
  isolation, and guarded testing endpoints.
- Storybook source checks and visual acceptance cover shared UI and package
  rendering for `@init/ui` and `@init/photon-base-kit`.

Implemented gap closures:

- Npm package coverage previously audited package manifests but not public
  export entrypoints. `contracts/coverage-matrix.contract.test.ts` now adds
  package-export rows discovered from real package manifests.
- Public package imports previously depended on partial framework smoke tests.
  `contracts/package-api.contract.test.ts` now imports every discovered public
  export through the consumer-facing package path, verifies generated `dist`
  JavaScript and declaration artifacts where packages publish them, and maps
  high-risk exports to runtime or source-contract tests.
- Rebrand coverage previously scanned only the test harness and package mirrors.
  `contracts/branding-regressions.contract.test.ts` now scans `tests`,
  prepared npm/PHP package mirrors, `demo/nextjs`, and `demo/laravel` source,
  config, and docs while excluding dependency caches and generated bundles.

Mock, stub, and route-interception audit:

- `tests-real/auth/auth-credentials.spec.ts` uses `page.route` only for password
  recovery success/error UI branches and a provider config failure branch. These
  branches are cheaper and safer to force in-browser than mutating real mail or
  external provider services; login/register credentials still use the real
  Laravel API and database.
- `contracts/e2e-defaults.contract.test.ts` injects a fake `fetch` into
  `createE2eStack` only to verify guarded failure behavior before the real stack
  wait. The real endpoint path is covered by Laravel tests and real-stack flows.
- The remaining contracts inspect real source, manifests, generated artifacts,
  or package imports. They should not replace real browser/API coverage for
  user flows, only keep expensive checks bounded.

Duplication and weight decisions:

- Auth, public runtime, and workspace paths intentionally have both source
  contracts and real browser tests. The contracts catch ownership/API drift
  quickly; the browser tests prove SSR, hydration, cookies, and database flows.
- Coverage matrix and package API contracts overlap on package exports by design:
  the matrix answers "which test owns this surface", while the API contract
  proves the public import path and generated artifacts actually work. High-risk
  package API coverage metadata is accepted only from suites that run in
  `test:fast` or `test:acceptance`: contracts, state tests, and real-stack
  Playwright tests.
- The heaviest fast-contract items are the clean consumer framework checks in
  `contracts/framework-sdk.contract.test.ts`; the latest measured full contract
  run in the container passed 111 tests in 141.607 seconds. The added branding
  and package API guards increased the fast-path by a small source-scan/build
  audit cost, but they stay in `test:contracts` because the package API check
  rebuilds dist packages in isolated staged worktrees and imports generated
  package artifacts without launching the full real stack.
- Browser-rendered Storybook visuals and composed Laravel + Next.js E2E remain
  in acceptance, not the default fast path, because they are valuable but slower
  than source/state contracts.

Explicit remaining gaps:

- Third-party OAuth providers and mail delivery are not exercised against
  external services; the project validates its callback, credential, cookie, and
  UI contracts locally.
- Full visual diff and composed real-stack coverage is acceptance-level. Local
  development should run focused contracts/state tests first, then acceptance
  before merging risky frontend or integration changes.

## Real Stack Validation

```bash
cd tests/nextjs
pnpm e2e:real:config
pnpm e2e:real:up
pnpm e2e:real:run
pnpm e2e:real:down
```

`E2E_DB_RESET_MODE` defaults to `each` for deterministic browser tests. Use
`E2E_DB_RESET_MODE=once` only for local exploratory runs where shared state is
acceptable.

The compose wrapper stores a generated `E2E_TEST_ENDPOINT_TOKEN` in
`tests/.env.e2e.local` and reuses that same token for the split `config`, `up`,
and `run` commands. `pnpm e2e:real:down` removes the generated local token file.
Keep `.env.e2e.example` at `change-me`; the Laravel test service refuses to
start with that placeholder and only enables destructive testing endpoints when
`E2E_ALLOW_DATABASE_RESET=true` and the database points at the disposable E2E
Postgres database.

The wrapper also prepares the package workspace link before compose runs:
`tests/pkg` points directly at `NPM_PKG_DIR` (default
`/home/user/ws/apps/photon/pkg`, the in-repo vendored workspace), so the harness
exercises the package-owned Storybook stories and config without copying or
patching the shared package tree. `tests/laravel/composer.local.json`
is regenerated from the committed `composer.local.json.example` fixture.

## Acceptance Command

```bash
cd tests/nextjs
pnpm test:acceptance
```

This combines the fast suite with the composed Laravel + Next.js + Playwright
real browser suite. The command also runs the full Laravel Feature/Unit suite
inside the Laravel compose service, builds Storybook, runs the browser-rendered
package visual matrix, and always tears the compose stack down through a shell
trap when a later step fails.

## Laravel API Suite

```bash
cd tests/nextjs
pnpm laravel:test
```

This runs `php artisan test` inside the Laravel compose service against
`postgres_test` and emits the current API route list to
`/tmp/photon-api-routes.json` inside the container.

## Storybook Visual Suite

```bash
cd tests/nextjs
pnpm test:storybook:visual
```

This builds Storybook, serves the static bundle through a local Node server, and
runs Playwright against the package visual matrix story for `@init/ui`
and `@init/photon-base-kit` across the registered themes.

## Laravel Bootstrap Check

```bash
cd tests/nextjs
pnpm laravel:bootstrap:check
```

This verifies the documented setup can install Composer dependencies, list API
routes, and run the testing endpoint feature tests from a clean dependency tree.
