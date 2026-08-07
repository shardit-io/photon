# Agent context entry point

The lead-agent rules and many subagent prompts look in `.agents/context/` for
`BUSINESS.md`, `AI_INDEX.md`, and `GLOSSARY.md`. The real files live under
`demo/` / package-level `docs/` directories in this repo; this folder is a thin
index that points to them so an agent walking the convention finds the truth
without searching the tree.

## Canonical sources

| Convention path                     | Actual location                                                 | Purpose                                                |
|-------------------------------------|------------------------------------------------------------------|--------------------------------------------------------|
| `.agents/context/BUSINESS.md`       | [`demo/PHOTON_BUSINESS.md`](../../demo/PHOTON_BUSINESS.md)       | Product / business model for Photon                    |
| `.agents/context/AI_INDEX.md`       | [`AI_INDEX.md`](AI_INDEX.md) (this dir, kept fresh)              | Bounded-context index for AI navigation                |
| `.agents/context/GLOSSARY.md`       | per bounded context: `demo/laravel/docs/GLOSSARY.md`, `demo/nextjs/src/application/photon/docs/GLOSSARY.md`, `pkg/php/.../docs/GLOSSARY.md` | Per-context terminology — there is no single root one  |
| `CLAUDE.md` (project instructions)  | [`CLAUDE.md`](../../CLAUDE.md)                                   | Repo layout, commands, rules                           |
| Stand AI overview                   | [`demo/AI.md`](../../demo/AI.md)                                 | Live stand architecture overview                       |
| Laravel-side conventions            | [`demo/laravel/CLAUDE.md`](../../demo/laravel/CLAUDE.md)         | Laravel/Pint/Pest/Filament conventions                 |

## Intentional decisions

Controversial or non-obvious decisions go in
[`THATS_THE_WAY_IT_SHOULD_BE.md`](THATS_THE_WAY_IT_SHOULD_BE.md) so future agents
do not re-litigate them.

## Architecture decision records

Per-package ADRs live next to the package they govern:
[`pkg/php/photon-foundation/photon/docs/adr/`](../../pkg/php/photon-foundation/photon/docs/adr/).
The previously-duplicated repo-level `docs/adr/` archive has been folded into
the package archive — there is now a single ADR catalogue.
