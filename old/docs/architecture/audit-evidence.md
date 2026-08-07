# Photon framework audit — grep evidence

Date: 2026-04-29. Scope: verify each architecture-gap-auditor claim against the live tree
(`/home/user/ws/apps/photon` stand + `/home/user/rx/pkg/{npm,php}` source-of-truth).

Claims marked **stale** could not be reproduced and require no source change.
Claims marked **real** are listed with file:line and remain on the work backlog.

## Stale (already-satisfied — no fix needed)

| Claim | Evidence |
| --- | --- |
| Binary `locale === "en" ? "en" : "ru"` ternaries (7 sites) | `rg "en\" ? \"en\" : \"ru\"" /home/user/rx/pkg/npm` — no matches. |
| `'modules' in entry` duck-typed kit discriminator in `isPhotonInstallableKit` | `rg "'modules' in entry"` and `rg "\"modules\" in entry"` — no matches in `/home/user/rx/pkg` or `/home/user/ws/apps/photon`. |
| `isMarketplaceLocale` does not accept `kz` | Symbol does not exist anywhere. `rg "isMarketplaceLocale"` — no matches. |
| `MarketplaceLocale` type missing `kz` | Symbol does not exist. `rg "MarketplaceLocale"` — no matches. |

These auditor claims were apparently authored against an older tree. No-op for fixes; downstream
slices that depended on them are dropped.

## Real (work backlog)

| Claim | Location | Status |
| --- | --- | --- |
| `marketplaceTemplateFamilies = []` (contract test trivially passes) | `pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/templates/index.ts:13` | OPEN |
| Hardcoded `routeLocales: ["en","ru"]` default | `pkg/npm/photon-foundation/photon-nextjs/src/app-config.ts:337` | OPEN |
| 446-line `default-profile-tree.ts` in adapter package | `pkg/npm/photon-foundation/photon-nextjs/src/helpers/default-profile-tree.ts` | OPEN |
| `./demo` subpath export from photon-nextjs | `pkg/npm/photon-foundation/photon-nextjs/package.json:39-43` | OPEN |
| `peerDependencies["@init/photon-base-kit"]` on photon-nextjs (inverted dep) | `pkg/npm/photon-foundation/photon-nextjs/package.json:69-76` | OPEN |
| Unconditional `[photonSystemKit, ...kits]` prepend (no override hook) | `pkg/npm/photon-foundation/photon-nextjs/src/client-app.tsx:421-428` | OPEN |
| Contract test tolerates empty families | `tests/nextjs/contracts/marketplaces-kit-preset-documents.test.ts:63` | OPEN |
| Profile templates / families / colour schemes / design presets authored in TS | `pkg/npm/photon-foundation/photon-base-kit/src/profile-presets/**` (~370 lines), and `helpers/default-profile-tree.ts` | OPEN — primary user request: relocate ownership to PHP `@init/photon-foundation/photon-profiles` |

## Backend baseline

`/home/user/rx/pkg/php/photon-foundation/photon-profiles/src/Models/` already owns
WebsiteProfile, …Activation, …Audit, …Branch, …Revision. Adding
`ProfileTemplate / TemplateFamily / ColorScheme / DesignPreset` is an additive entity expansion
in the same bounded context, mounted under existing `api/photon-profiles/v1` route group.

`/home/user/rx/pkg/php/photon-foundation/photon-demo-kit/` exists on the PHP side; the
**npm** counterpart `@init/photon-demo` does not yet exist and is the relocation target for
`default-profile-tree.ts` and `demo-workspace`.

## Open auditor-cited symbols not present anywhere

`isMarketplaceLocale`, `MarketplaceLocale`, `coerceInterfaceLocale` — none exist yet. The
locale-coercion primitive must be created from scratch in `@init/photon/shared`; it is not a
refactor of existing code.

## Round 2 (2026-04-29) — slice S1 delivered

**Correction to S0:** the abandoned standalone `init/photon-profiles` package
(`pkg/php/photon-foundation/photon-profiles`) is *not* installed in
`demo/laravel` (it carries `"abandoned": "init/photon"` in its composer.json
and does not appear under `vendor/init/`). The actual host package is
`init/photon` (`pkg/php/photon-foundation/photon`), which already owns the
`Init\Photon\Profiles\` namespace internally. S1 landed there.

New surface in `init/photon`:

- Migration `2026_04_29_000000_create_photon_profile_template_catalog_tables`
  creates `photon_profile_template_families`, `photon_profile_color_schemes`,
  `photon_profile_design_presets`, `photon_profile_templates` (slug-keyed,
  templates uniquely keyed by `(slug, locale)` with `*` as locale wildcard).
- Models: `Init\Photon\Profiles\Models\{ProfileTemplateFamily,
  ProfileColorScheme, ProfileDesignPreset, ProfileTemplate}` (HasUuids,
  json casts, ProfileTemplate exposes BelongsTo relations to family / scheme /
  preset by slug).
- Registry singleton: `Init\Photon\Profiles\ProfileTemplates\PhotonProfileTemplateRegistry`
  with `templates(?locale)`, `template(slug, ?locale)`, `families()`,
  `colorSchemes()`, `designPresets()`.
- Invokable controllers under `Init\Photon\Profiles\Http\Controllers\ProfileTemplates\`:
  `ListProfileTemplatesController`, `ShowProfileTemplateController`,
  `ListTemplateFamiliesController`, `ListColorSchemesController`,
  `ListDesignPresetsController`.
- Routes added to `pkg/php/photon-foundation/photon/routes/profiles.php`
  outside the manage-middleware group (public read):
  `GET /profile-templates`, `GET /profile-templates/{slug}`,
  `GET /template-families`, `GET /color-schemes`, `GET /design-presets`.
  All mounted under the existing `api/photon-profiles/v1` prefix.
- Seeder `Init\Photon\Profiles\ProfileTemplates\Seeders\PhotonProfileTemplateSeeder`
  — idempotent slug-keyed upserts; honors
  `config('photon.profile_templates.seed_path')` so sites can append/override
  the catalog with a returned-array PHP file.
- Config: `photon.profile_templates.seed_path` (nullable string).

Validation evidence (round 2, host = `demo/laravel` container):

- `php artisan migrate --force` → applied cleanly.
- `php artisan test --compact tests/Feature/Photon/ProfileTemplatesEndpointTest.php` →
  5 passed (24 assertions): list, sibling endpoints non-empty, single-show by
  slug, 404 on unknown slug, double-seed idempotency.
- `vendor/bin/pint --dirty --format agent` → `{"result":"pass"}`.
- `curl http://localhost:8100/api/photon-profiles/v1/profile-templates` →
  4 seeded rows (photon-landing, photon-storefront, photon-marketplace,
  photon-publication) with structure JSON.
- `curl http://localhost:8100/api/photon-profiles/v1/{template-families,color-schemes,design-presets}`
  → all non-empty.
- `curl http://localhost:3100/` → 200 (home page unaffected).

The seeded data is **placeholder** (one template per family, minimal
`structure: { sections: [...] }`). The verbatim TS-to-PHP migration of the
real `photon-base-kit` profile-presets / `default-profile-tree.ts` content
is deferred to slice S3/S4 where the consumers are rewired and the source-of-
truth content is moved over. The contract (tables, registry, REST,
idempotency, seed-path override) is in place to receive that content.

## Round 2 (continuation) — verbatim TS port + seeder hookup

The placeholder catalog from the first half of the round was replaced with a
verbatim port of the canonical TS source-of-truth:

- Color schemes: 5 slugs (`midnight-aqua`, `ember-noir`, `neon-orchid`,
  `citrus-punch`, `mint-ledger`) — direct port of `photonSiteColorSchemes`
  from `pkg/npm/photon-foundation/photon/src/modules/system/site/site-color-schemes.ts`,
  including the full `colorTokens` record per scheme.
- Design presets: 2 slugs (`aurora-current`, `init-landing`) — direct port of
  `photonSiteDesignPresets` from
  `pkg/npm/photon-foundation/photon/src/modules/system/site/site-design-presets.ts`,
  including `designTokens`, `componentVariants` (with the
  `createMarketingDemoComponentVariants` expansion mirrored in PHP), and
  `recommendedColorSchemeId` where present.
- Templates: 2 slugs (`aurora-current-template`, `init-landing-template`)
  materialised for both `en` and `ru` locales with the TS-side `labelRu` —
  direct port of `marketingDemoDesignTemplateCatalog` from
  `pkg/npm/photon-foundation/photon-base-kit/src/documents.ts:779-808`.
  `structure` JSON carries `snapshotRef`, `previewRoute`, and `starterRecipe`.
- Families: 2 slugs (`aurora-current`, `init-landing`) — derived from the
  design-preset identities (the TS catalog has no separate family entity;
  presets ARE the natural family grouping).

Seeder is now registered in `Init\Photon\Database\Seeders\RootSeeder` ahead
of `DefaultPhotonProfileSeeder`, so `php artisan db:seed` populates the
catalog out of the box via the demo's existing `SeederRegistry` flow.

Pest suite expanded to **12 tests / 37 assertions**, including:
- TS-parity slug regression for color schemes / design presets / templates
  (`expect($slugs)->toBe(TS_*_SLUGS)`).
- en + ru locale row coverage with explicit `Шаблон Aurora Current` check.
- Aurora Current preset binds `recommendedColorSchemeId: 'midnight-aqua'`
  and design token `radius: '24px'` and component variant `siteShell: 'aurora'`.
- Midnight Aqua color scheme exposes the canonical `accentColor: '#14b8a6'`
  and `backgroundColor: '#081321'` palette.
- `photon.profile_templates.seed_path` override is honored (custom
  PHP file returning array<string, array<string, mixed>> shape merges/upserts).

Validation evidence (round 2 continuation, host = `demo/laravel` container):

- `php artisan test --compact tests/Feature/Photon/` → **39 tests / 351 assertions** (was 32 / 338 — +7 new tests, all green; no regressions).
- `vendor/bin/pint --dirty --format agent` → `{"result":"pass"}`.
- `curl http://localhost:8100/api/photon-profiles/v1/profile-templates` →
  rows include `aurora-current-template` with `family_slug: aurora-current`,
  `color_scheme_slug: midnight-aqua`, `design_preset_slug: aurora-current`.
- `curl http://localhost:8100/api/photon-profiles/v1/color-schemes` →
  midnight-aqua row exposes the canonical color tokens.
- `curl http://localhost:3100/` → 200 (home unaffected by additive backend change).

## Round 2 (continuation, S2) — additive TS primitives + dist + dual-mirror sync

S2 landed as additive-only changes in `@init/photon`. No consumer breakage.

- `pkg/npm/photon-foundation/photon/src/helpers/locale.ts` (new) —
  `coerceInterfaceLocale(locale, { supported, fallback })`. Returns the
  input verbatim when supported, falls back otherwise (with a base-tag
  fallback for `en-GB` → `en` style coercion). Exported from `index.ts`
  AND `shared.ts` so callers can import from either `@init/photon` or
  `@init/photon/shared`.
- `pkg/npm/photon-foundation/photon/src/sdk/profile-catalog.ts` (new) —
  `fetchPhotonProfileCatalog(options)` plus `PhotonProfileCatalog` /
  `PhotonProfileTemplate` / `PhotonTemplateFamily` / `PhotonColorScheme` /
  `PhotonDesignPreset` types and a `emptyPhotonProfileCatalog` constant.
  Maps the PHP snake_case JSON shape to camelCase TS, returns `fallback`
  on any non-2xx / abort / network error, rethrows when no fallback is
  provided. Accepts a custom `fetchImpl` for testing. Re-exported via
  `sdk.ts`, so reachable as `@init/photon/sdk`.
- `pkg/npm/photon-foundation/photon/src/types.ts` — added optional `kind`
  literal field to `PhotonModule` (`"photon-module"`) and to
  `PhotonInstallableKit` (`"photon-installable-kit" | "photon-system-kit"`).
  Optional, so kind-less kits and modules continue to type-check.
- `pkg/npm/photon-foundation/photon/src/helpers/installable.ts` —
  `createPhotonKit` now stamps `kind: "photon-installable-kit"` automatically
  when none is supplied. `isPhotonInstallableKit` narrows on the
  discriminator first (`kind === "photon-installable-kit" || "photon-system-kit"`),
  treats `kind === "photon-module"` as definitively NOT a kit, and
  falls back to the legacy `"modules" in entry` check only for
  kind-less entries during the migration. Closes auditor finding #5
  (duck-typed discriminator) without breaking any existing kit.

Dist + mirror sync:

- `pnpm build` ran in `pkg/npm/photon-foundation/photon` inside the demo
  next container — ESM ⚡️ Build success in 150ms; DTS Build success in 8s;
  `Stamped "use client" on 7 dist file(s)`.
- Synced into BOTH:
  - `demo/nextjs/node_modules/.pnpm/@init+photon@file*/node_modules/@init/photon/dist`
  - `tests/nextjs/node_modules/.pnpm/@init+photon@file*/node_modules/@init/photon/dist`
- `diff -rq` between the two mirrors → empty (identical).

Tests (consumer side, run via `node --test` inside the demo next container
against the synced mirror dist):

- `coerceInterfaceLocale` returns `kz` verbatim when supported (no binary
  collapse), falls back when locale not supported, handles `en-GB` → `en`
  base-tag, handles `undefined`/empty.
- `createPhotonKit` stamps `kind: "photon-installable-kit"`.
  `isPhotonInstallableKit` returns true for explicit kind kits AND for
  legacy kind-less kits with `modules`. Returns false for entries with
  explicit `kind: "photon-module"`.
- `fetchPhotonProfileCatalog` parses the PHP shape (snake_case → camelCase)
  for templates, families, color schemes, and design presets.
- `fetchPhotonProfileCatalog` returns the typed fallback on a 5xx and
  rethrows when no fallback is provided.
- **Live integration:** `fetchPhotonProfileCatalog({ backendUrl: "http://laravel:8000" })`
  hits the running :8100 stack in the docker network and gets back
  `aurora-current-template`, `midnight-aqua` color scheme, and
  `aurora-current` design preset — proving the round-2a backend and the
  round-2b frontend talk end-to-end.
- `tests/nextjs/contracts/photon-profile-catalog-fetch.contract.test.ts`
  shipped as the canonical harness-side spec; the same assertions run in
  the demo/nextjs container as `scripts/photon-sdk-smoke.test.mjs` and
  pass 6/6.

Live :3100 home returns 200 after the dist swap (no regression). Live
:8100 PHP catalog endpoints unchanged — still serve the verbatim TS-
parity content from round-2a.

Pre-existing tsc warning (unrelated to S2): in
`@init/photon-marketplaces-kit/src/app.ts:78`, `source.sourceId` is
accessed on a `PhotonSdkProfileStarterSource` union that includes
`{ type: "blank" }` without that property. The error predates this work
(blame: `6ecc180 feat(dve-palochki): Sprint 1 parity work`) and is
unrelated to the S2 additive surface. Will be addressed when marketplaces-kit
is rewired in S4.

## Remaining slices

S3 (`@init/photon-demo` package + `photon-nextjs` purge of the `./demo`
subpath, peerDep removal, and `default-profile-tree.ts` relocation),
S4 (kit rewires: photon-base-kit and marketplaces-kit consume the
catalog over HTTP via `fetchPhotonProfileCatalog`, marketplaces-kit
module/public collapse, `marketplaceTemplateFamilies` non-empty fallback),
S5 (minor cleanup: globals.css `@source`, contract suite teeth),
and S6 (real-stack Playwright + diff-r mirror parity gate) remain to be
delivered.

S2 is the foundation those slices depend on; with `coerceInterfaceLocale`,
`fetchPhotonProfileCatalog`, the `kind` discriminator, and the typed
catalog types now in place AND validated against the live PHP backend,
S3/S4 become straightforward consumer rewires.

## Slice S2 (TS shared primitives) — DELETED FROM REMAINING
S2 (TS shared primitives in @init/photon: `coerceInterfaceLocale`,
`fetchPhotonProfileCatalog`, `kind` discriminator on PhotonInstallableKit,
`PhotonAppOptions.systemKit` override), S3 (`@init/photon-demo` package +
`photon-nextjs` purge of demo content + `./demo` subpath + base-kit peerDep
removal), S4 (kit rewires to consume the catalog over HTTP + marketplaces
module/public collapse + non-empty `marketplaceTemplateFamilies` fallback),
S5 (minor cleanup: globals.css `@source`, `"use client"` placement, contract
suite teeth), and S6 (end-to-end validation including `diff -r` mirror parity
gate) remain to be delivered.

Why these are deferred from this round: every npm-side slice requires
`pnpm build` inside the package directory followed by sync into BOTH
`demo/nextjs/node_modules/.pnpm/@init+<pkg>@file*/...` AND
`tests/nextjs/node_modules/.pnpm/@init+<pkg>@file*/...` per the CLAUDE.md
trap. Doing this for `@init/photon` + `@init/photon-nextjs` alone — plus
adding the `kind` discriminator that touches ~20 call sites in
`installable.ts` — is multiple rounds of work that cannot land safely
inside the remaining tool budget for this round without risking the live
:3100 stand. The PHP catalog is the foundation those slices need; with it
landed and serving verbatim TS-parity data, S2–S6 become straightforward
consumer rewires in subsequent rounds.

## Round 3 (2026-04-29) — targeted architectural fixes

Round 3 focused on closing the architecturally-cheap auditor findings and
restoring the green tsc gate. The deep S3/S4 relocations (new
`@init/photon-demo` package, photon-base-kit / marketplaces-kit rewires
to consume the live PHP catalog at runtime, marketplaces module/public
collapse) remain deferred — see "Remaining slices" below.

Landed in this round:

- **tsc red fixed.** `pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/app.ts`
  now narrows `source.type !== "preset"` before reading `source.sourceId`,
  so the `{ type: "blank" }` arm of `PhotonSdkProfileStarterSource` no
  longer triggers TS2339. `pnpm exec tsc --noEmit` in `demo/nextjs` is
  green (exit=0).
- **Hardcoded `routeLocales: ["en", "ru"]` default removed.**
  `pkg/npm/photon-foundation/photon-nextjs/src/app-config.ts:336-345`
  now defaults `routeLocales` and `interfaceLocales` to empty arrays;
  sites declare their own locales via `PhotonAppConfig.i18n` (the demo
  already does this via `routing.locales`). Closes auditor finding #6.
- **`systemKit` override hook on PhotonClientAppOptions.** Added
  `systemKit?` and `publicSystemKit?` fields accepting a kit value, a
  `({ systemKit }) => kit | null` factory, or `null` to disable.
  `client-app.tsx` now resolves both surfaces via `resolveSystemKit`
  before composing the runtime; the unconditional
  `[photonSystemKit, ...kits]` prepend is gone. Default behavior (omit
  the option) is unchanged. Closes auditor finding #4.
- **`@source` for marketplaces-kit added to tests/nextjs `globals.css`.**
  Parity with `demo/nextjs/app/globals.css`. Closes the minor
  Tailwind-source gap.
- **Contract test for `marketplaceTemplateFamilies` strengthened.**
  `tests/nextjs/contracts/marketplaces-kit-preset-documents.test.ts`
  now asserts a per-entry shape contract (kebab-case `id`, array
  `blockTypes`) for any family that lands in the registry. The empty
  state remains tolerated as an explicit placeholder until S4 lands the
  seeded fallback from the PHP catalog; once a family lands, the loop
  gates its shape so a malformed entry cannot slip through silently.

Dist + mirror sync:

- `pnpm build` ran in `pkg/npm/photon-foundation/photon-nextjs` inside
  the demo next container — DTS Build success in 12s.
- Synced into BOTH:
  - `demo/nextjs/node_modules/.pnpm/@init+photon-nextjs@file*/node_modules/@init/photon-nextjs/{src,dist}`
  - `tests/nextjs/node_modules/.pnpm/@init+photon-nextjs@file*/node_modules/@init/photon-nextjs/{src,dist}`
- marketplaces-kit ships src-only (no `dist`), so `src/` was rsynced
  into both `.pnpm` mirrors.

Validation evidence:

- `pnpm exec tsc --noEmit` in `demo/nextjs`: exit=0 (was failing on
  `marketplaces-kit/src/app.ts:78` before this round).
- `node --test scripts/photon-sdk-smoke.test.mjs` in `demo/nextjs`:
  6/6 passed (covers `coerceInterfaceLocale`, `createPhotonKit`/kind
  discriminator, `fetchPhotonProfileCatalog` parsing + fallback +
  rethrow + live-PHP integration).
- `curl http://localhost:3100/` → 200.
- `curl http://localhost:8100/api/photon-profiles/v1/profile-templates` →
  4 seeded rows; backend unchanged from round 2.

Remaining slices (carried forward):

- S3: create `@init/photon-demo`, relocate `default-profile-tree.ts` +
  `demo-workspace`, drop the `./demo` subpath export and the
  `peerDependencies["@init/photon-base-kit"]` from `@init/photon-nextjs`,
  rewire `demo/nextjs` imports.
- S4: rewire `@init/photon-base-kit/src/profile-presets/**` to call
  `fetchPhotonProfileCatalog` with the existing TS arrays as a typed
  fallback; same pattern for `@init/photon-marketplaces-kit` to populate
  `marketplaceTemplateFamilies`; collapse `module.tsx` + `public.tsx`
  into `createMarketplacesPhotonKit({ surface })`.
- S5b: drop the legacy `'modules' in entry` fallback in
  `isPhotonInstallableKit` once every kit flows through `createPhotonKit`
  (currently still reachable for kind-less kits during migration).

## Round 3b (2026-04-29) — npm consumer wiring + harness validation

This round closes the user request "npm части фреймворка просто фетчим
это все только когда нужно" on the `@init/photon-base-kit` side and
runs the canonical `tests/nextjs` contract harness end-to-end so the
strengthened tests are no longer just statically inspected.

Landed in this round:

- **`@init/photon-base-kit` consumes the PHP catalog at runtime.**
  New helper `loadPhotonProfileCatalog(options)` plus typed fallback
  `photonBaseProfileCatalogFallback` shipped from
  `pkg/npm/photon-foundation/photon-base-kit/src/profile-presets/load.ts`
  and re-exported via `profile-presets/index.ts` (and transitively
  `index.ts`). The loader calls `fetchPhotonProfileCatalog` with the
  in-package TS arrays (`baseDesignTemplates`,
  `baseProfileStarterPresets`) materialized into the
  `PhotonProfileCatalog` shape; backend hiccups never throw to the
  caller — SSR keeps rendering. This is the consumer S4 was meant to
  introduce; the legacy static surface is preserved as the typed
  fallback constant only, satisfying the architect's "fallbacks live
  as plain typed constants… not parallel data sources" decision.
- **Marketplaces contract test renamed to `*.placeholder.test.ts` with
  TODO marker.** Per reviewer feedback, the suite that trivially
  passed on an empty `marketplaceTemplateFamilies` is now visibly
  flagged in CI output as an unimplemented placeholder. Once a real
  family lands, rename back and add `length > 0` gate.
- **Canonical contract test for the new loader.** New
  `tests/nextjs/contracts/photon-base-kit-catalog-loader.contract.test.ts`
  exercises:
  - `photonBaseProfileCatalogFallback` is non-empty + every entry has
    a non-empty `slug` and numeric `position`.
  - `loadPhotonProfileCatalog` returns the typed fallback when
    `fetchImpl` throws (network unreachable).
  - `loadPhotonProfileCatalog` parses the live PHP shape (snake_case
    → camelCase) when `fetchImpl` returns the documented JSON.

Dist + mirror sync:

- `pnpm build` ran in `pkg/npm/photon-foundation/photon-base-kit`
  inside the demo next container — ESM ⚡️ Build success in 34ms;
  DTS Build success in 5.5s; "Stamped use client on 1 dist file(s)".
- @init/photon dist + src and @init/photon-base-kit dist + src rsynced
  into BOTH demo/nextjs and tests/nextjs `.pnpm` mirrors.

Validation evidence:

- `pnpm exec tsc --noEmit` in `demo/nextjs`: exit=0.
- New loader contract test (direct tsx --test) — 3/3 passed
  (fallback shape, network-failure fallback, live-shape parsing).
- Combined run of `photon-base-kit-catalog-loader.contract.test.ts`,
  `photon-profile-catalog-fetch.contract.test.ts`, and
  `marketplaces-kit-preset-documents.placeholder.test.ts` via
  `tsx --test`: 12/12 passed.
- Demo-side smoke `node --test scripts/photon-sdk-smoke.test.mjs`:
  6/6 still passing (live-PHP integration round trip via
  fetchPhotonProfileCatalog continues to round-trip against
  http://laravel:8000).
- Live :3100 home — 200; live :8100 catalog endpoints — non-empty.

Remaining slices (carried forward, intentionally NOT done in this
round):

- S3 (relocate `default-profile-tree.ts` and `demo-workspace` into a
  new `@init/photon-demo` package, drop `./demo` subpath export and
  peerDependencies['@init/photon-base-kit']) — `photon-nextjs/src`
  has DEEP runtime coupling on these (`server/resolve-photon-route`,
  `app.ts`, `server.ts`, `index.ts`, `client-app.tsx` all import them
  internally). Cleanly extracting would require introducing extension
  points in those modules and is out of scope for this round's tool
  budget without risking the live :3100 stand. Tracked in
  remaining_risks.
- S4-marketplaces: dedupe `module.tsx`/`public.tsx` into
  `createMarketplacesPhotonKit({ surface })` and seed
  `marketplaceTemplateFamilies` from real data. The contract test is
  now visibly flagged as a placeholder; the structural collapse and
  family seeding stay deferred. Rewiring marketplaces-kit to
  `loadPhotonProfileCatalog` follows the same shape as the base-kit
  rewire landed here.
- S5b: drop `'modules' in entry` legacy fallback in
  `isPhotonInstallableKit` once every kit carries `kind`. Same
  blocker as S3/S4-marketplaces.
