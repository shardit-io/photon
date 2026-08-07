# Repository Guidelines

## Project Structure & Module Organization

This repository is the Photon stand, not the framework source itself. `demo/` is the live user-facing stack: `demo/nextjs` serves the Next.js app on port 3100, and `demo/laravel` serves the Laravel API/admin host on port 8100. `tests/` mirrors that stack for contracts, state tests, Storybook checks, Playwright, and Laravel integration coverage. Shared package dependencies are mirrored through `demo/pkg` and `tests/pkg`, which point at `/home/user/rx/pkg`. Root `src/Pages` contains stand-level PHP page aggregate examples, while `docs/` holds runbooks, cookbooks, and architecture notes.

## Build, Test, and Development Commands

Use Docker for project-specific work.

```bash
cd demo && docker compose up -d
make nextjs        # enter the Next.js container
make laravel       # enter the Laravel container
```

Inside `demo/nextjs`, run `pnpm dev`, `pnpm build`, `pnpm exec tsc --noEmit`, and `pnpm lint` for local frontend development, production build validation, TypeScript checks, and Biome linting. Inside `demo/laravel`, run `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, and `vendor/bin/phpstan analyse --memory-limit=2G` for Pest, formatting, and static analysis. For harness validation, use `cd tests/nextjs && pnpm test:fast`; run `pnpm test:acceptance` before merging broad runtime or integration changes.

## Coding Style & Naming Conventions

TypeScript and TSX use Biome with tab indentation and double quotes. Keep one React component per file where practical, and prefer existing `src/application/*` boundaries over ad hoc shared folders. PHP follows Laravel 12 conventions, explicit types, descriptive method names, and Pint formatting. Framework behavior belongs in packages; `demo/nextjs` and `demo/laravel` should stay thin adapters.

## Testing Guidelines

Put contract tests in `tests/nextjs/contracts/*.test.ts`, state tests in `tests/nextjs/tests-state`, Storybook checks in `tests/nextjs/tests-storybook*`, real-stack Playwright specs in `tests/nextjs/tests-real`, and Laravel tests under `demo/laravel/tests` or `tests/laravel/tests`. Name tests after the behavior they protect. Run the narrowest relevant suite while iterating, then the broader suite for cross-cutting changes.

## Commit & Pull Request Guidelines

Recent history uses concise Conventional Commit style, especially `docs: ...` for documentation-only changes. Keep commits focused, include regenerated package `dist` files when package sources change, and do not mix unrelated dirty work. Pull requests should describe the changed surface, list commands run, link the related issue or task, and include screenshots for visible UI changes.

## Agent-Specific Instructions

Read `.agents/context/AI_INDEX.md` and `GEMINI.md` before broad exploration. Do not run repository-wide searches outside this working tree. Respect intentional decisions in `.agents/context/THATS_THE_WAY_IT_SHOULD_BE.md`.
