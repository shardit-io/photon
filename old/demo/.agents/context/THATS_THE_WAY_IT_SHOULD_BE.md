# Intentional Decisions

This file records non-obvious decisions that future agents must
respect rather than "fix". If a decision is recorded here, do not
revert it without explicit user approval.

## Inspector density: single compact mode (8.md iter 2)

The inspector originally shipped with a `comfortable` / `compact`
toggle. The toggle was retired in 8.md iter 2 — only `compact` is
shipped, the `PhotonInspectorDensityProvider` no longer accepts a
density argument, and the `InspectorDensityToggle` component was
deleted.

**Why**: The user explicitly asked for an Unreal Engine Details panel
density. Two density modes meant we had to ship a "good" compact and
a "good enough" comfortable, which led to neither being polished.
With one mode the layout is consistent and we can spend the polish
budget once.

**How to apply**: If you ever need a roomier mode (e.g. for
accessibility), add it as a new token bundle behind a new context
provider, do not re-introduce a global toggle.

## Profile seeding: helper exists, runtime wiring is per-host (8.md iter 4)

`collectPhotonProfileSeedSiteSettings` produces the seed payload that
satisfies "after profile creation, the database is the source of
truth — no in-code defaults at runtime". The helper is intentionally
pure: each profile-creation pipeline (demo runtime, Laravel
`CreatePhotonProfileController`, downstream consumers) wires it into
its own persistence path.

**Why**: Profile creation goes through different paths depending on
the runtime. A demo workspace persists into `localStorage`, the
Laravel backend persists into `photon_site_settings` rows. Coupling
the helper to a specific runtime would force the others to fork.

**How to apply**: When adding a new profile-creation flow, call
`collectPhotonProfileSeedSiteSettings({ interactionSurfaces })` and
merge the result into the persisted `site.settings`. Do not rely on
runtime fallbacks to definition defaults — the contract is "DB only".

## Inline editable text pre-fills with placeholder on first edit

`InlineEditableText` (canvas-trigger-stage) starts the input with the
displayed placeholder text when no override exists yet. Clicking and
blurring the input persists the placeholder as the new value.

**Why**: Combined with the Laravel
`InteractionsPhotonSiteSettingsExtension::normalize` whitelist fix
that now preserves `canvasStageOverrides`, this is the bridge that
materializes definition defaults into the database on the user's
first interaction without requiring eager seeding for every surface
on profile creation.

**How to apply**: When refactoring the inline editable, do not
"reset" the input to empty on click — that breaks the materialization
flow and revives the "displayed text reverts to default after save"
class of bugs.

## Host services facade must be memoized at the PhotonNextjsPage boundary

Inline closures for `services.resolvePage` / `services.resolveDashboard`
in `photon-page.tsx` were the root cause of a 180-request fan-out
during a single edit session (8.md iter 1). The fix is the `useMemo`
around `hostServices` and `normalizedInitialPage`.

**Why**: Many host effects depend on the `services` reference. Inline
recreation per render cascades into `hydrateResolvedPage` re-firing,
which fans out a `pages/resolve` call per sibling page in the
workspace.

**How to apply**: If you add new fields to `services`, keep the
memoized facade pattern. The regression test
`admin-resolve-fanout.spec.ts` enforces a hard upper bound of 25
`/photon/v1/pages/resolve` calls per session.

## Drafts are local-only — server is contacted only on manual Save (9.md)

`useStudioPersistence` writes the working draft to IndexedDB on a
180ms debounce (`studio-browser-storage.ts` wraps `idb`), and that is
the *only* place draft state is persisted between blurs. The previous
`saveDocument("autosave")` effect that fired `pageService.savePage`
in the background was deleted; the network is contacted exclusively
from the user clicking the Save button (which triggers
`saveDocument("manual")`).

**Why**: Background autosave-to-server (a) flooded the network on
every blur, (b) ran the post-save resolve-cascade, and (c) made the
"Sync pending" UI label confusing because there was no real
distinction between local and server state. Drafts already live in
IndexedDB — the server commit is a discrete user-controlled step.

**How to apply**: Do not re-introduce a background server-autosave.
If a project ever needs scheduled commits, model it as an explicit
"auto-commit" feature on the workspace level, separate from the
draft-in-IDB layer. The `getSaveButtonMeta` copy is intentionally
just `Draft pending` / `Saved` — no `Sync` wording.

## Library usage scan caches per-route + has stable callback identity (9.md)

`componentLibraryUsageProvider` (in `photon-studio-surface.tsx`) is
the source of "Used in N pages" badges in the palette library tab.
It used to fan out N `pages/resolve` calls (one per catalog route)
on every studio re-render because its `useCallback` closed over
`page.pages`, whose identity churned on every save. The fix has two
parts:

1. The provider's deps are now just `[pageService]`; all other
   inputs (current selection, locale, page set) are read through
   `usageProviderInputsRef` so identity stays constant.
2. Resolved usages per route are cached in `usageRouteCacheRef` and
   invalidated only when `(contentLocale, selectionKey,
   currentHeadRevisionId)` change.

**Why**: The visible "5+ resolves on every blur" flood was this
fan-out re-firing through the palette panel's effect.

**How to apply**: Do not put `page.pages`, `currentSelection`, or
any object reference in the provider's `useCallback` deps. Read
those inputs from the ref. If you add a new global parameter that
should invalidate the cache, add it to the cache-invalidation
useEffect's deps.

## navigationSnapshotKey must not contain resolvedPage content (9.md)

`navigationSnapshotKey` is used as a React `key` on
`PhotonStudioWithSiteSubtabs`. Putting `JSON.stringify(resolvedPage.{...})`
into that key — which the original code did via a
`resolvedPageFingerprint` memo — meant **every** fresh page resolve
unmounted and remounted the entire Studio: all effects re-fired,
all in-flight `pages/resolve` calls were aborted, the new mount fired
its own resolves, and on and on. This was the source of the
175-request `(canceled)` flood the user observed on initial admin
page load.

**Why**: The fingerprint pattern was meant to "force a refresh on
content change", but content updates already flow through React
reconciliation (`page` prop) and through the Studio's own
`syncExternalState` effect. There was no actual remount-on-content
requirement — only the unintended consequence of cancelling every
network request and re-firing every effect.

**How to apply**: Keep `navigationSnapshotKey` based purely on
user-selected identity: `${currentPath}:${routeLocale}:${contentLocale}:${profileId}:${branch}:${revisionId}`.
If you ever need to remount the Studio on a deeper signal, find a
narrower trigger (workspace switch already remounts via the branch
segment of the key); never put a stringified payload into a React
`key`. The contract test
`admin-runtime-performance.contract.test.ts → "navigationSnapshotKey
does not include resolvedPage content fingerprint"` enforces this.

## Host hydrate dedupes by (path, revision, selection, locale) (9.md)

`useEffect` in `host/page.tsx` records the most recent
`hydrationKey` in `lastHydratedKeyRef`. If the next render computes
an identical key — typically because a save round-tripped through
`currentHeadRevisionId` — the effect early-returns instead of
firing another `pages/resolve`.

**Why**: A successful save bumps `currentHeadRevisionId`, which
used to trigger a redundant resolve for data the studio already
held in its store via `syncExternalState`.

**How to apply**: When extending the hydrate effect, make sure any
new input that should invalidate the cached page is included in
`hydrationKey`. If a future change wants the host to receive the
saved page directly (skipping resolve entirely), have the studio
report it via a callback rather than re-deriving from the store.

## Marketplaces kit — registry conventions

`@init/photon-marketplaces-kit` (foundation:
`marketplaces-foundation/photon-marketplaces-kit`) is the registry
for marketplace template families. No families currently ship; the
following conventions apply to any future family added to the kit
and must not be revised without explicit user approval.

1. **Source-export packaging.** The package follows the
   `commerce-foundation` pattern (`main: "./src/index.ts"`,
   `exports` pointing to `./src/*`), not the `photon-foundation`
   tsup-prebuilt `dist/` pattern. This avoids the "rebuild +
   commit dist after every src edit" friction recorded in
   `MEMORY.md`. The published bundle ships sources; consumers
   compile through their own bundler (Next.js).

2. **Block-type namespacing.** All marketplace blocks are named
   `marketplaces.<family-id>.<block-id>`. The kit's uniqueness
   contract test enforces no overlap with `commerce-photon`,
   `photon-base-kit`, or other registered kits.

3. **Site-frame ownership.** A family's site-frame extension may
   own header sub-nav, mobile bottom-bar, and footer columns. It
   must **not** register a cart action — the cart icon comes from
   `commercePhotonSiteFrameExtension`. The marketplaces site-frame
   `order` is `30` so it composes after commerce (`order: 20`)
   and auth.

## Inspector section titles must look uniform

Section headers (`PhotonInspectorSection variant="section"`,
`NonInlineFieldShell`, `RepeaterItem`) must not carry any trailing
content — no count badges, no chips, no inline pills. Just the caret
and title text. Sections must read as a uniform list; differing
widths break visual rhythm.

**Why:** When auto-sections gained a `length` count badge they
visibly stretched wider than neighbouring sections without badges
(`Logo image`, `Utility links`, `Category links`). The user
explicitly asked that section titles look identical across the
inspector.

**How to apply:** Trailing count badges are reserved for `variant="group"`
only (e.g. `Контент 14`, `Стиль 1`, `Layout 16`). If a section feels
like it needs a count, that is the signal to promote it to a group
instead.

## Site-frame contributions: register capability, not rendered JSX

**Decision:** Site-frame extensions across all package types (auth, commerce,
publication, marketplaces) register *capability metadata* via
`definePhotonSiteFrameContribution(...)` into named slots (`header.actions`,
`footer.legal`, etc.). Per-profile UX (visibility, label override, order)
lives in DB as cascadable items in `siteSettings.contributionOverrides`,
resolved at render time through the existing generic cascade resolver
(`override-resolution.ts`). The host renders contributions via their
own `component`; it never knows individual contribution ids.

**Why:** The plan's audit showed kits had been duplicating capability
registration as block inspector fields (`cartLabel`, `cartHref`,
`accountLabel`, `accountHref`, `supportLinks`, `legalLinks`, `items`).
Those fields were either dead inspector entries (`cartLabel`, `cartHref`)
or live but disconnected from the actual capability source — confusing.
Single contribution registry collapses both layers into one mechanism.

**How to apply:**
- Packages: register every header/footer/mobile-bar capability through
  `definePhotonSiteFrameContribution`. Public-package and public+admin packages
  expose them on `createXxxPhotonAppModule().siteFrameContributions`.
- Kit blocks: render through `usePhotonResolvedSlot(slot)` (or
  `useResolvedSlot` for non-Photon-context contexts). Do not redeclare
  the same capability as block-prop fields. Inspector controls go through
  the `contribution-list` field-kind with `slotId` pointing at the slot id.
- Override storage: the cascade resolver already knows the scope ladder
  (`package-default → site → … → workspace-draft → user-session`). Don't
  invent parallel override stores.
- Slot declaration: `definePhotonSlot` is open registry; kits may
  declare their own slots. Core declares the standard 7 (`header.utility`,
  `header.navigation`, `header.prominent`, `header.actions`,
  `footer.navigation`, `footer.legal`, `mobile-bottom-bar.items`).
