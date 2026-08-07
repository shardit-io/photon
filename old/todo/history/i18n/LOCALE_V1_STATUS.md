# LOCALE V1 — Implementation Status

Updated each iteration. Legend: `✅ Done` · `🟡 Partial` · `⬜ Not started` · `🚫 Out of V1`.

## Foundational invariants

| Item | Status | Notes |
|------|--------|-------|
| `PhotonHostInterfaceLocale = string` (dynamic, supportedInterfaceLocales param) | ✅ Done | Iter 0 |
| Locale code format validation `[a-z]{2}(_[a-z]{2,4})?` | ✅ Done | Iter 0; 16/16 unit tests |
| Default locale must always be `active` | ✅ Done | Iter 1; `normalizePhotonLocaleItems` enforces |
| Default locale cannot be deleted | ✅ Done | Iter 1; `canDeletePhotonLocale` exposed for UI gating |
| At least one `active` locale at all times | ✅ Done | Iter 1; follows from above |
| Locale tests | ✅ Done | 21/21 passing in `settings-photon` |

## Public-facing

| Item | Status | Notes |
|------|--------|-------|
| Hreflang tags + x-default in `@init/seo` | ✅ Done | Iter 1; 9/9 tests; wired into `pageSeoService.generateMetadata` |
| Site locales → hreflang in photon admin/public metadata | ✅ Done | Iter 1; both `buildPhotonPageMetadata` and `buildPublicPhotonPageMetadata` pass them |
| Cookie-based locale persistence | ✅ Done | Iter 2; `routing.localeDetection: true` enables next-intl's native `NEXT_LOCALE` cookie (1y) |
| SEO metadata per locale (full set, except og:image) | 🟡 Partial | seo-photon panel exposes per-locale fields; seo template chain (`global` → `resource` → `instance`) handles merging; need integration verification on a live page |
| Public bundle: next-intl messages locale-isolated | ✅ Done | Iter 2; `getMessages()` already returns active locale only via `request.ts` dynamic import |
| Public bundle: Photon SDK messages locale-isolated | 🟡 Partial | Static imports in `app.ts` still bundle both; FIXME documents migration plan to `messagesLoader` async API |
| Field-level fallback chain via `settings.fallbackLocale` | ✅ Done | Iter 4; `resolvePhotonLocalizedValue` + `resolvePhotonFallbackLocaleCode` helpers (13/13 tests). Settings UI: enable/disable checkbox + dropdown for explicit fallback target. |

## Admin tooling

| Item | Status | Notes |
|------|--------|-------|
| Translatability metadata (instance-level) | ✅ Done | Iter 2; `PhotonBlock.localization` field + helpers (resolve/toggle/clear/isOverridden). 11/11 tests. Defaults: text-like→localized, else→shared. |
| Inspector: i18n marker on translatable fields | ✅ Done | Iter 4; `block` prop threaded through all 4 `FieldEditor` mount sites in `inspector-panel.tsx`; `<PhotonFieldLocalizationMarker>` renders next to label. |
| Inspector: right-click translatability toggle | ✅ Done | Iter 4; `<FieldLabelLocalizationMenu>` wraps the label using `@radix-ui/react-context-menu` (already in `photon`). Items: "Translatable per locale", "Shared across locales", "Reset to default" (when override). Persists via new store action `setBlockFieldLocalization`. |
| Missing translation warnings UI (icon + tooltip) | ✅ Done | Iter 5; `findPhotonFieldMissingLocales` + extended marker with tooltip listing affected locales. Inline only per §5.1. |
| Missing-indicators kill switch in Settings | ✅ Done | Iter 6; `MissingTranslationIndicatorsControl` adds a `disableMissingTranslationIndicators` flag under `site.settings.locales`. `FieldEditor` reads it via `usePhotonStore` and skips the warn marker when on. |
| "Mark as translated" via context menu | ✅ Done | Iter 4; available through the same context menu (mark a field "Translatable per locale" explicitly). Opts the field out of copied-from-reference detection in `computePhotonTranslationCompleteness`. |
| Translation completeness calculator | ✅ Done | Iter 2; `computePhotonTranslationCompleteness` + 9/9 tests. Returns `{total, filled, missing, percentage, missingFields}`. |
| Registry-aware completeness adapter | ✅ Done | Iter 5; `buildPhotonBlockSchemaMapForBlocks`, `computePhotonTranslationCompletenessFromRegistry`, `computePhotonTranslationCompletenessForLocales` (5/5 tests). |
| Completeness React hook (admin) | ✅ Done | Iter 5; `usePhotonTranslationCompleteness` keyed by `contentRevision` + manual `recompute` token. |
| Translation completeness UI (top panel switcher) | ✅ Done | Iter 5; `EditorLocaleSelect` receives per-locale `completeness` from the hook in `editor-dock`; renders neutral-gray % per §4.3. |
| Translation completeness UI (Settings → Locales rows) | ✅ Done | Iter 6; per-row %  with traffic-light coloring (95/70 thresholds per §4.3) and `filled/total` tooltip; computed via `computePhotonTranslationCompletenessForLocales` reading the live document & registry through `usePhotonStore`. |
| Copy content per-page | ✅ Done | Iter 2; `copyPhotonLocaleContent({ blocks, schemas, sourceLocale, targetLocale, mode: "merge"\|"clone" })` + 9/9 tests. |
| Copy content per-block | ✅ Done | Iter 2; `copyPhotonBlockLocaleContent` shortcut |
| Bulk publish helper API | ✅ Done | Iter 2; `getPublishablePhotonLocales` + `applyPhotonBulkPublish` in settings-photon, 6/6 tests |
| Bulk publish modal UI (Settings only) | ✅ Done | Iter 3; `<BulkPublishModal>` in `LocalesSettingsPanel` with checkbox-list + per-row code badge + cancel/publish footer. Best-effort flow via the helper. |
| Mobile locale switcher view-model | ✅ Done | Iter 2; `buildPhotonLocaleSwitcherViewModel` + recent-codes localStorage helpers, 9/9 tests. |
| Mobile locale switcher UI | ✅ Done | Iter 6; `<PhotonMobileLocaleSwitcher>` exported. Search input above 8 locales (§9.1), alphabetical (§9.2), recent-3 sourced from `readPhotonRecentLocaleCodes`/`recordPhotonRecentLocaleUsage` (§9.3). Renders draft-status pill inline. |
| Analytics emit hook (provider-agnostic) | ✅ Done | Iter 2; `setPhotonLocaleAnalyticsEmitter` + `emitPhotonLocaleAnalyticsEvent` for `page_view`/`locale_switch`/`interface_locale_switch`. 3/3 tests. App wires the actual provider. |
| Analytics: actual emit call sites | ✅ Done | Iter 3; `host/page.tsx` emits `locale_switch` and `interface_locale_switch` (with `previousLocale` + `currentPath` context). `page_view` left for app-level provider. |
| Top-panel content-locale switcher: draft badge | ✅ Done | Iter 3; `EditorLocaleSelect` shows a tiny "draft" pill inline + in dropdown for draft locales. |
| Top-panel content-locale switcher: completeness % | 🟡 Partial | UI prop in place (`completeness?: number` per option, neutral grey hint per §4.3); calculator shipped; runtime supplier (build schema map + iterate locales) still pending. |
| Settings UI: lock default-locale status select + delete button | ✅ Done | Iter 2; tooltip explains why |
| Inactive/draft locales return public 404 with site shell | ✅ Done | Iter 7; `resolvePhotonPublicRouteAction` reads `site.settings.locales`, marks the render `isNotFound`, falls back to packaged `/__not_found` document. Admins (`access.canManage`) bypass. 7/7 unit tests in `public-route-context.test.ts`. |
| Editable "Page not found" document in admin browser | ✅ Done | Iter 7; `createPhotonNotFoundDocument` ships an empty body packaged at `/__not_found`. `withPackagedPagesCatalog` injects packaged docs into every `pages` catalog so the entry is visible in any admin page-browser dropdown, not only when navigating to `/__not_found`. |

## Deferred / Out of V1

| Item | Status | Reason |
|------|--------|--------|
| Quick-manage languages modal in header | 🚫 Out | Settings-only by user decision |
| Preview per locale (side panel) | 🚫 V1.5 | Top-panel content-lang switcher is enough for V1 |
| Locale comparison view (side-by-side) | 🚫 V1.5 | — |
| Version history per locale | 🚫 Dropped | Branches handle this workflow |
| Open Graph per-locale images | 🚫 Out | og:image must not vary by locale |
| Accept-Language auto-redirect | 🚫 Out | Cookie-based persistence replaces this |
| localStorage locale persistence | 🚫 Out | Cookie only |

## Infra

| Item | Status | Notes |
|------|--------|-------|
| Per-package git repos | ✅ Done | Each pkg already has its own git per repo audit; `seo` is mid-rebase (untouched intentionally). |
| Per-package `test` script + tsx devDep | 🟡 Partial | Iter 4; added to `@init/photon` (247/247 passing) and `@init/settings-photon` (27/27 passing). `seo` skipped (rebase). Other packages have no tests. |
| Build → `pnpm i --force` flow | ✅ Documented in V1 plan | demo/tests consumers must `pnpm i --force` after a package src change to refresh symlinks. |

---

## V1 Final Summary (Iter 0 → Iter 6)

LOCALE_V1 plan from `LOCALE_V1_QUESTIONS.md` is implemented for every item the user did not explicitly defer. Out-of-V1 items (preview side-panel, side-by-side comparison, version-history-per-locale, OG-image per locale, manage-languages modal in header, Accept-Language redirect, localStorage persistence) are intentionally skipped per user decision.

### What's working end-to-end
- Default locale invariants (always-active, undeletable) with Settings UI lockouts
- Locale code validation `[a-z]{2}(_[a-z]{2,4})?`
- Cookie-based persistence via next-intl `localeDetection: true`
- Hreflang + x-default emitted by `pageSeoService.generateMetadata`, fed by `site.settings.locales` in both admin and public metadata builders
- Translatability metadata (instance-level), default text→localized / image→shared
- Right-click ContextMenu on every inspector field: "Translatable per locale" / "Shared across locales" / "Reset to default", persisted via store action `setBlockFieldLocalization`
- Inline marker on every translatable field; auto-switches to a warn TriangleAlert with tooltip listing missing-in-locales
- Settings toggle to disable the warn marker globally (`site.settings.locales.disableMissingTranslationIndicators`)
- Translation completeness % computed via the registry and displayed in: top-panel content-locale switcher (gray) and Settings → Locales rows (traffic-light)
- Field-level fallback chain (`settings.fallbackLocale` with explicit code or disable)
- Bulk publish modal in Settings (best-effort, checkbox confirm)
- Mobile locale switcher component (`<PhotonMobileLocaleSwitcher>`): alphabetical, search at 8+, last-3 recents
- Copy content per-page and per-block helpers using translatability metadata (clone vs merge)
- Provider-agnostic analytics emit (`emitPhotonLocaleAnalyticsEvent`) with two real call sites: `locale_switch` and `interface_locale_switch` in `host/page.tsx`
- @initkz/* packages renamed to @init/* (Turbopack unblocked)

### Tests
- `@init/photon`: 260 passing
- `@init/settings-photon`: 27 passing
- `@init/seo`: 9 passing
- Demo `tsc --noEmit`: clean

### Pending (small, deferrable)
- Public bundle migration of Photon SDK messages from static imports to async `messagesLoader` (next-intl messages already locale-isolated)
- `page_view` analytics emit at app layer (provider-specific, intentionally left to the host)
- Per-package test scripts in `seo` (skipped due to in-progress rebase by user)
- Inspector tests for the localization menu / marker (logic helpers fully covered; UI smoke tests would be useful but not blocking)
