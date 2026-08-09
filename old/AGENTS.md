# Repository Guidelines (Old Stack - Laravel + Next.js)

## Project Structure & Module Organization

This repository contains the `old/` PHP/Laravel + Next.js stand implementation of Photon:
- `demo/` is the live user-facing stack: `demo/nextjs` serves the Next.js app on port 3100, and `demo/laravel` serves the Laravel API/admin host on port 8100.
- `tests/` mirrors that stack for contracts, state tests, Storybook checks, Playwright, and Laravel integration coverage.
- `pkg/` contains shared PHP and npm package workspace vendored directly in-repo at `old/pkg/`. `demo/pkg` and `tests/pkg` link to `old/pkg`.
- `docs/` holds runbooks, cookbooks, decisions, usecases, and architecture notes for the old implementation.

## Build, Test, and Development Commands

Use Docker for project-specific work on the `old` stack. Commands inside containers are run via Docker compose:

```bash
cd old/demo && docker compose up -d
make nextjs        # enter the Next.js container
make laravel       # enter the Laravel container
```

Inside `demo/nextjs`, run `pnpm dev`, `pnpm build`, `pnpm exec tsc --noEmit`, and `pnpm lint` for local frontend development, production build validation, TypeScript checks, and Biome linting.

Inside `demo/laravel`, run `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, and `vendor/bin/phpstan analyse --memory-limit=2G` for Pest testing, formatting, and static analysis.

When modifying npm packages under `old/pkg/npm/*`, prebuilt `dist/` must be rebuilt and synced:
```bash
cd old/tests/nextjs && pnpm sync:kit <pkg>
```
Remember to commit regenerated `dist/` files alongside source code.

For harness validation, use `cd old/tests/nextjs && pnpm test:fast`; run `pnpm test:acceptance` before merging broad runtime or integration changes.

## Coding Style & Naming Conventions

TypeScript and TSX use Biome with tab indentation and double quotes. Keep one React component per file where practical, and prefer existing `src/application/*` boundaries over ad hoc shared folders. PHP follows Laravel 12 conventions, explicit types, descriptive method names, and Pint formatting. Framework behavior belongs in packages; `demo/nextjs` and `demo/laravel` should stay thin adapters.

## Testing Guidelines

Put contract tests in `tests/nextjs/contracts/*.test.ts`, state tests in `tests/nextjs/tests-state`, Storybook checks in `tests/nextjs/tests-storybook*`, real-stack Playwright specs in `tests/nextjs/tests-real`, and Laravel tests under `demo/laravel/tests` or `tests/laravel/tests`. Name tests after the behavior they protect. Run the narrowest relevant suite while iterating, then the broader suite for cross-cutting changes.

## Commit & Pull Request Guidelines

Use concise Conventional Commit style, especially `docs: ...` for documentation-only changes. Keep commits focused, include regenerated package `dist` files when package sources change, and do not mix unrelated dirty work. Pull requests should describe the changed surface, list commands run, link the related issue or task, and include screenshots for visible UI changes.

## Agent-Specific Instructions

Read `.agents/context/AI_INDEX.md`, `CLAUDE.md`, and `GEMINI.md` before broad exploration. Do not run repository-wide searches outside this working tree without checking the root [`doc/INDEX.md`](../doc/INDEX.md). Respect intentional decisions in `.agents/context/THATS_THE_WAY_IT_SHOULD_BE.md` and `docs/decisions/`.

