# Photon AI Index

## Runtime Surfaces

- Public runtime renders live website pages and must keep the initial browser graph free of editor, studio, and admin-only modules.
- Admin runtime renders the Photon workspace under `/photon-admin` and may use editor/studio capabilities.
- Shared public components can branch by runtime mode, but public mode must not statically import admin-only code. Use lazy imports only for capabilities that are intentionally user-triggered.

## Backend Proxy Boundary

- Browser-to-Laravel traffic goes through `nextjs/app/api/backend/[...path]/route.ts`.
- Allowed proxied routes are registered by module policies and merged through `nextjs/src/modules/app/backend-proxy-policies.ts`.
- When a frontend service adds or changes an API call, add a policy entry and update `nextjs-tests/contracts/backend-proxy-frontend-endpoints.contract.test.ts`.

## Search

- Storefront search links must target public pages on the public runtime.
- Workspace search links must target `/photon-admin` pages on the admin runtime.
- Search dialog styling must inherit the active runtime theme root: admin uses `photon-builder-theme-root`, public uses `photon-public-runtime`.

## Interactions

- Builder UI should expose `Actions`, `Guards`, `Surfaces`, and `Toasts`; `Surfaces` is the compatibility/advanced layer, not the primary authoring model.
- Public/core owns only the generic execution pipeline: resolve trigger binding, resolve action, evaluate guard chain, run guard action when blocked, otherwise run the main action.
- Packages own concrete trigger slots, action definitions, guard definitions, guard evaluators, renderers, and resource selectors. Generic header/shell code must not branch on auth/search/cart ids, routes, roles, or resource shapes.
- Explicit guards fail closed when their evaluator is missing unless the guard definition deliberately sets `missingEvaluatorPolicy: "allow"`.
- Interaction execution returns `PhotonInteractionExecutionResult`; builder rows should surface statuses such as `missing-evaluator`, `missing-action`, `missing-renderer`, `blocked`, and `fallback` instead of silently no-oping.

## Component Library

- Reusable component sources live in `site.settings.componentLibrary.items`; public documents should place them only through the generic `photon.component-reference` block.
- Public rendering resolves references locally, remaps source ids per placement, and returns no public output for missing/deleted items. Builder/admin may show warnings.
- Deleting a library source must not leave unresolved public references. Workspace usages block delete; current document/site-frame usages can be detached to copies through an explicit builder command before delete.
- Studio hosts should provide `componentLibraryUsageProvider` backed by persisted pages and site frame data. Results should distinguish `currentDocument`, `siteFrame`, and `workspacePage`.
- The `componentLibraryUsageProvider` workspace scan must not refire on per-keystroke document/site/pageSettings/workspace changes; it depends only on the set of library item ids and the active palette tab being `library`.
- The provider's `useCallback` in `photon-studio-surface.tsx` closes only over `pageService`. All other inputs (selection, locale, page set) are read from `usageProviderInputsRef` so its identity stays stable. Per-route resolved usages live in `usageRouteCacheRef` and are invalidated only when `(contentLocale, selectionKey, currentHeadRevisionId)` change.

## Inspector Density (UE-style compact)

- `PhotonInspectorDensityProvider` exposes a single `compact` token bundle. There is no toggle. Tokens cover row min-height (24px), label-gutter width (112px), section padding, header tab styling, and the standard inline input class.
- `FieldEditor` splits inputs into `INLINE_FIELD_KINDS` (text/url/color/number/select/toggle) — single-row layout with a fixed-width label gutter on the left, a 1px vertical divider, and the value column on the right — and block-style kinds (textarea, repeater, image, object) which keep the stacked layout.
- Object and repeater fields render through `NonInlineFieldShell` with a caret-folding header so deep nested config can be folded away (Unreal Details-panel style). Each repeater item is also independently collapsible via the `RepeaterItem` component.
- The `PhotonInspectorSection` primitive replaces card-style sections. Body is unmounted when collapsed so heavy children pay no render cost.
- Inspector top tabs are `Block | Surfaces | Layout | Page`. `Surfaces` (only when the block has trigger slots) hosts the trigger sub-tabs that used to live at the very top of the inspector. `Layout` (only when the block has a `layout` field group) renders that group as its own panel — separating positioning/sizing from block-content config the way Unreal puts Transform at the top. The Block tab is now a flat list of `Style` / `Content` / extra groups via `PhotonInspectorSection`, no inner tab strip. The locale switch was retired — language selection lives outside the inspector.
- Inspector scroll containers use `.photon-inspector-scroll` for a 6px scoped scrollbar override (global default is 12px which is too wide for the inspector column).

## Marketplaces Kit

- `@init/photon-marketplaces-kit` (in `pkg/npm/marketplaces-foundation/photon-marketplaces-kit`) is the registry for marketplace profile template families. Currently empty (no families shipped); the registry shape, namespaced block types `marketplaces.<family-id>.<block-id>`, and contract scaffolding in `tests/nextjs/contracts/marketplaces-kit-preset-documents.test.ts` are in place for future families.
- The kit reuses `commerce-photon` blocks for cart/checkout/orders/product-detail/grid; it does NOT register a cart icon (commerce-photon owns it). Marketplaces site-frame `order: 30` composes after commerce.

## Site-frame contributions (new in `pkg/npm/photon-foundation/photon/src/helpers/contributions/`)

- Replaces the legacy `createPhotonSiteFrameExtension` with a slot+contribution model. Plan: `tmp/site-frame-contributions-plan.md`. Decision: `THATS_THE_WAY_IT_SHOULD_BE.md` "Site-frame contributions: register capability, not rendered JSX".
- Slots are open-registry (`definePhotonSlot(...)`); core ships 7 standard slots auto-seeded into every app: `header.utility`, `header.navigation`, `header.prominent`, `header.actions`, `footer.navigation`, `footer.legal`, `mobile-bottom-bar.items`. Kits may declare more.
- Packages register capability via `definePhotonSiteFrameContribution({ id: "<package>.<feature>", slot, defaults, configurable, isAvailable, component })`. Wired into `createXxxPhotonAppModule().siteFrameContributions` (added to `PhotonAppModule` shape). `resolvePhotonAppConfig` aggregates and validates uniqueness + slot existence.
- Per-profile overrides live in `siteSettings.contributionOverrides` as cascadable items (`PhotonContributionOverride extends PhotonCascadable`). The cascade resolver from `helpers/override-resolution.ts` is reused — same scope ladder (`package-default → site → … → workspace-draft → user-session`).
- Render path: `usePhotonResolvedSlot(slot)` (kit blocks) or `useResolvedSlot(slot, registry, overrides, context)` (lower-level). Renders contributions via `contribution.component`.
- Inspector field-kind: `"contribution-list"` with a `slotId` field-config; renders a toggle per contribution backed by a `scope: "workspace-draft"` override write. Phase C.2 will extend with reorder/expand/reset UX.
- Migration status: 4 packages migrated parallel to legacy (auth, commerce, marketplaces-kit, publication). Kit blocks (header/footer/mobile-bar) render via contributions with legacy props fallback. Phase B.6 finale (atomic legacy delete) is pending. Cross-package pnpm-cache means demo runtime needs `pnpm install --force` chain for the new contributions to register.

## Profile Seeding

- `collectPhotonProfileSeedSiteSettings({ interactionSurfaces })` is the canonical helper for snapshotting surface defaults into a serializable `site.settings` payload at profile creation. Photon's contract is: after a profile is created, the database is the source of truth — runtime never falls back to in-code surface or block definition defaults.
- The Laravel `interactions` site-settings extension preserves both `policies` and `canvasStageOverrides` in addition to the legacy whitelist (`actionInstances`, `triggerBindings`, `guardInstances`); without those keys the studio's per-state overrides revert on save.

## Studio Render Performance

- The host services facade (`services.resolvePage`, `services.resolveDashboard`) and the normalized initial page must be memoized at the `PhotonNextjsPage` boundary. Inline closures there cascade into a `pages/resolve` fan-out across every sibling page in the workspace via the host hydrate effect.
- `FieldEditor` is `React.memo`-wrapped on (field, blockId, value, absolutePath, hidePathLabel). The inline `onChange`/`onFocus` closures from the inspector are intentionally excluded — the store is the source of truth on commit.
- The studio's pages/resolve regression budget is 25 calls per session (see `tests/nextjs/tests-real/runtime/admin-resolve-fanout.spec.ts`).
- The host hydrate effect dedupes by `(currentPath, currentHeadRevisionId, selectionKey, contentLocale)` via `lastHydratedKeyRef` — a manual save's revision bump no longer triggers a redundant `pages/resolve` for data the studio store already holds.
- `navigationSnapshotKey` (the React `key` on `PhotonStudioWithSiteSubtabs`) is composed of identity only: `${currentPath}:${routeLocale}:${contentLocale}:${profileId}:${branch}:${revisionId}`. It must not include the resolved page payload — doing so remounts the entire Studio on every fresh resolve, which in turn cancels in-flight requests and re-fires every effect, producing a `(canceled)` `pages/resolve` flood. Content updates flow through the `page` prop via reconciliation and the studio's `syncExternalState` effect.

## Drafts and Save (local-only model)

- The studio writes the working draft to IndexedDB on a 180ms debounce via `studio-browser-storage.ts` (`idb` wrapper). This is the only persistence path between blurs.
- The network is contacted **only** from the manual Save button (`saveDocument("manual")` in `useStudioPersistence`). There is no background `saveDocument("autosave")` effect — it was removed because drafts already live locally and the prior implementation flooded the network on every blur.
- The autosave-toggle UI (`Autosave` checkbox) and the related "Sync pending" / "Synced" copy were retired. The save button label is `Draft pending` (unsaved) or `Saved`.
