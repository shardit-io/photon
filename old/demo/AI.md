# AI Handoff

Read these files first:

1. `PHOTON_BUSINESS.md`
2. `AI.md`
3. `../CLAUDE.md` / `../AGENTS.md`
4. `../.agents/context/AI_INDEX.md` — bounded-context map
5. `../.agents/context/THATS_THE_WAY_IT_SHOULD_BE.md` — intentional decisions

- `pkg`
  Is the vendored package workspace under `old/pkg`. `demo/pkg` and `tests/pkg`
  are symlinks into it.

## Runtime expectations

- Main local website host port: `3100`
- Main local Laravel host port: `8100`
- Root compose should keep containers idle by default.
- Do not make compose auto-start dev runtimes.
- The user wants to enter containers and start dev processes manually.

## Practical workflow

When touching package code:

1. edit package files
2. if Next consumes the package, run `pnpm install` in `nextjs`
3. run `pnpm exec tsc --noEmit`
4. run `pnpm build`
5. if runtime behavior matters, restart `pnpm dev`
6. verify the actual HTML/runtime on `http://localhost:3100`

When touching Laravel integration:

1. keep package/app separation clean
2. preserve package routes/contracts
3. verify endpoints on `http://localhost:8100/api/...`

## Validation checklist

Before saying a task is done, check the relevant subset:

- `http://localhost:3100` responds
- `http://localhost:8100/api/photon/v1/documents/home` responds
- `nextjs` typecheck passes
- `nextjs` build passes
- if package code changed, `nextjs` has refreshed its local dependency snapshot
- public preview still looks like a product surface
- anonymous header and admin header were validated in the correct auth state instead of being compared blindly
- admin modes still work conceptually with auth, autosave, local draft recovery and media flow

## Documentation boundaries

- `PHOTON_BUSINESS.md` is product/business context only
- `AI.md` is implementation handoff and non-negotiable engineering context
- `../CLAUDE.md` is the primary agent instruction file for this stand
- `../AGENTS.md` is the repository-level guideline for all AI assistants

Do not turn `PHOTON_BUSINESS.md` into a technical manual.
