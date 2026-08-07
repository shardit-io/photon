# AI Handoff

Read these three files first:

1. `PHOTON_BUSINESS.md`
2. `MANUAL.md`
3. `AI.md`

If you read them carefully, you should not need extra verbal context.

## What this project is

Photon is a package-first website editing framework.

- Public users see a normal website.
- Authenticated admins unlock editing on that same website.
- Laravel produces and persists manifest documents.
- Next.js renders and edits those manifests.
- Domain-specific features should arrive as separate npm/composer integration packages, not as ad hoc core-app hacks.

This is not meant to become a fake admin clone or a detached CMS page editor.

## Product rules you must preserve

- The website itself is the canvas.
- Anonymous state must feel like a polished real landing page, not a dev tool.
- Admin state adds editing chrome around the same live page.
- Public and admin headers are different states of the same product surface.
- Anonymous users should see a cleaner public shell, but it still has to feel premium and intentional.
- Do not mistake a missing admin dock in anonymous mode for a regression unless auth/admin state is actually active.
- There are three modes: `preview`, `content`, `builder`.
- `content` means inline editing directly on the rendered site.
- `builder` means structural editing, palette, inspector, DnD, collapse controls and layout composition.
- Public preview header/copy must stay product-facing. Do not replace it with internal engineering language like “adapter”, “wiring”, “shell”, etc.
- Visual consistency matters. New surfaces should match the existing radii, contrast, spacing and dark glass language.
- Palette cards stay minimal: icon + title is enough. Descriptions and capability hints belong in the inspector, not repeated everywhere.
- Avoid geometric drift. If the surrounding language is rounded and soft, do not introduce stray square or harsh cards without a strong reason.
- Horizontal composition is required. Nested split layouts and sticky rails are first-class product features, not side experiments.
- Media workflow is core. Uploads, previews, galleries and staged temporary media are part of the product, not a demo afterthought.

## Technical rules you must preserve

- Keep the system package-first.
- Foundation logic belongs in packages, not in giant app-only files.
- `nextjs` should stay a thin app adapter around auth, backend IO and runtime composition.
- `laravel` should stay a thin app host around the composer packages and auth stack.
- Use `dnd-kit` for builder drag-and-drop.
- Admin gating must use the existing auth module. Do not replace auth with demo-only hacks.
- Unsaved local edits must survive reload/accidental close through browser storage.
- Autosave must persist to Laravel when enabled.
- Temporary uploads must land in backend temp storage first, then be finalized by the document flow.
- Notifications should use the existing `shadcn/sonner` path, not layout-shifting inline status banners.
- Non-inline UI such as auth dialogs, website search and toast templates should be registered as package-owned Photon interaction actions backed by runtime-safe surfaces/toasts. Hosts compose definitions/renderers; demo code must not infer auth/search meaning from ids, routes or package internals.
- Builder interaction UX is action-first: packages declare trigger slots, allowed action/guard constraints, guards, and guard evaluators. The builder binds slots to action instances through `site.settings.interactions`, and legacy `interactionSurfaces` remains the storage layer for surface props/toast templates.
- Runtime trigger execution must stay generic: resolve slot binding, evaluate package-owned guards, execute the guard action when blocked, otherwise execute the main action. Core must not know auth/search-specific state.
- Reusable components belong in `site.settings.componentLibrary.items`; document placements should use the generic `photon.component-reference` block for references or cloned block trees for copies/detach. Public runtime must resolve references without importing studio/admin UI, while studio-only usage providers may add workspace-wide usage counts.
- Keep composer/npm local package integration working.

## Code organization requirements

- No more than one component per file.
- If a file becomes large, split logic into hooks/helpers or dedicated presentational components.
- Barrel files are allowed for stable public imports.
- Avoid giant “god components”.
- Avoid giant “god modules”.
- If you touch local npm package code, remember that `nextjs` consumes it through a local `file:` dependency snapshot.
- After package changes, run `pnpm install` in `nextjs` before trusting runtime behavior. Otherwise the app may still use an old package snapshot.

## Current repo map

- `nextjs`
  Thin app adapter.

- `laravel`
  Thin backend app host.

- `pkg/npm/photon-foundation/photon`
  Foundation runtime and studio shell.

- `pkg/npm/photon-foundation/photon-base-kit`
  Demo integration kit with real blocks/documents.

- `pkg/php/photon-foundation/photon`
  Laravel foundation package.

- `pkg/php/photon-foundation/photon-base-kit`
  Demo Laravel integration package.

- `pkg`
  Is a symlink to the shared package workspace under `/home/user/workspace/rx/pkg`.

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
- `MANUAL.md` is practical usage and extension docs
- `AI.md` is implementation handoff and non-negotiable engineering context

Do not turn `PHOTON_BUSINESS.md` into a technical manual.
