# GEMINI.md

This file provides project context and instructions for Gemini and Antigravity AI coding assistants working in this repository.

## Repository Layout & Architecture

This repository is a **stand** for the Photon framework, not the framework itself. Two parallel Next.js + Laravel + package-mirror trees live here:

- [demo/](file:///home/user/ws/apps/photon/demo/) — the live user-facing stand (Next on `:3100`, Laravel on `:8100`). This is where the user sees changes in the browser.
- [tests/](file:///home/user/ws/apps/photon/tests/) — the test harness mirror (contracts, state, Storybook, real-stack Playwright). Has its own [README](file:///home/user/ws/apps/photon/tests/README.md).
- [demo/pkg/](file:///home/user/ws/apps/photon/demo/pkg/) and [tests/pkg/](file:///home/user/ws/apps/photon/tests/pkg/) — symlinks to `/home/user/rx/pkg` (the real shared package workspace). All `@init/*` deps are `file:` references into this tree.

Foundation packages used by both apps:
- `pkg/npm/photon-foundation/{photon,photon-nextjs,photon-base-kit}` — Photon runtime, Next adapter, base kit
- `pkg/npm/{auth,commerce,publication,seo,settings,ui,marketplaces}-foundation/*` — domain packages
- `pkg/php/photon-foundation/*` — Laravel side of the same packages

Before starting non-trivial work, read:
- [.agents/context/AI_INDEX.md](file:///home/user/ws/apps/photon/.agents/context/AI_INDEX.md) (Context map)
- [.agents/context/THATS_THE_WAY_IT_SHOULD_BE.md](file:///home/user/ws/apps/photon/.agents/context/THATS_THE_WAY_IT_SHOULD_BE.md) (Intentional decisions)
- [demo/AI.md](file:///home/user/ws/apps/photon/demo/AI.md) (Live stand architecture overview)
- [demo/laravel/CLAUDE.md](file:///home/user/ws/apps/photon/demo/laravel/CLAUDE.md) (Laravel conventions)

---

## Critical Workflow: Package Dist Build & Sync

Source edits to `@init/photon`, `@init/photon-nextjs`, `@init/photon-base-kit`, and other packages under `/home/user/rx/pkg/npm/...` are invisible at runtime until you rebuild their `dist/` and sync them:

1. Rebuild the package:
   Run `pnpm build` inside the package directory under `/home/user/rx/pkg/npm/...`.
2. Sync built dist into both consumer node_modules (hashes change with lockfile):
   Find target paths using:
   ```bash
   find demo/nextjs/node_modules/.pnpm -maxdepth 5 -type d -name '@init+<pkg>@file*'
   find tests/nextjs/node_modules/.pnpm -maxdepth 5 -type d -name '@init+<pkg>@file*'
   ```
   Rsync or copy the `dist/` contents into each match's `node_modules/@init/<pkg>/dist/`.
3. Commit the rebuilt `dist` files alongside the source changes in the same commit.
4. Clear Next.js cache if needed: `rm -rf demo/nextjs/.next` and restart `pnpm dev`.

---

## Common Commands

Always execute commands in the correct working directory. Use Docker for project-specific container environments.

### Docker Containers (Host)
```bash
cd demo
docker compose up -d
make nextjs       # enter nextjs container
make laravel      # enter laravel container
```

### Next.js Container (`/workspace/nextjs`)
```bash
pnpm install              # installs and runs sync scripts
pnpm dev                  # runs dev server on http://localhost:3100
pnpm build                # production build check
pnpm exec tsc --noEmit    # TypeScript compiler check
pnpm lint                 # Biome lint checks
pnpm lint:fix             # auto-fix formatting/linting issues
```

### Laravel Container (`/var/www`)
```bash
php artisan test --compact                                  # run Pest test suite
php artisan test --compact --filter=TestName                # filter tests
vendor/bin/pint --dirty --format agent                      # apply Pint code-formatting (required after edits)
vendor/bin/phpstan analyse --memory-limit=2G                # static analysis (required)
```

### Test Harness (Host `tests/nextjs/`)
```bash
pnpm bootstrap:mirrors        # setup package + composer mirrors
pnpm test:fast                # run fast tests (contracts, state, storybook source)
pnpm test:contracts           # run source contracts only
pnpm test:acceptance          # run fast + Playwright real-stack + visual + Laravel
pnpm e2e:real:up              # spin up full Laravel + Next + PG containers
pnpm e2e:real:run             # run Playwright spec
pnpm e2e:real:down            # teardown environment
```

---

## Coding Style & Guidelines

- **TypeScript / TSX**: Use Biome with tab indentation and double quotes. One component per component file. Keep components focused, reusable, and avoid placing them in ad hoc folders.
- **PHP / Laravel**: Follow Laravel 12 conventions, specify explicit types, write descriptive method names, and format files via `pint --dirty --format agent`.
- **Framework Boundaries**: Keep `demo/nextjs` and `demo/laravel` thin adapters. Move complex framework/business logic to package directories under `/home/user/rx/pkg/`.
- **Aesthetics**: Follow the "web_application_development" instructions to maintain rounded, soft, and dark-glass visual styles. Do not introduce harsh edges or technical jargon on product surfaces.

---

## Verification & Testing Policy

- **Run Tests on Every Code Change**: Running tests is mandatory, not optional. Do not skip tests.
- **PHP Edits**: Run `pint`, `phpstan`, and `php artisan test --compact`.
- **TS/TSX Edits in packages**: Run `pnpm build` in the package, sync built `dist` files, and run `pnpm test:fast` in `tests/nextjs/`.
- **Lint/Compile Check**: Run `pnpm exec tsc --noEmit` and `pnpm lint` in the Next.js app/package directories.
