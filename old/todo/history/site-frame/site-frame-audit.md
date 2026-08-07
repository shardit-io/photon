# Site-Frame Extension API Audit Report

**Phase A & B Surface Area** | Prepared for contribution-based system migration

---

## 1. Implementation of `createPhotonSiteFrameExtension`

**Definition location:** [/home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/site-frame-extensions.ts:53-55](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/site-frame-extensions.ts#L53)

```typescript
export const createPhotonSiteFrameExtension = (
  extension: PhotonSiteFrameExtension,
): PhotonSiteFrameExtension => extension;
```

**Related types:** [/home/user/rx/pkg/npm/photon-foundation/photon/src/types.ts:1020-1047](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/types.ts#L1020)

- `PhotonSiteFrameExtension` (type) — container with id, label, order, header/footer slots
- `PhotonSiteFrameLinkItem` (type, line 893) — label, href, order, enabled, isVisible predicate
- `PhotonSiteFrameActionItem` (type, line 998) — extends LinkItem with kind, appearance, component, interaction, action
- `PhotonSiteFrameNavigationColumn` (type, line 1011) — title, links, order, enabled, isVisible
- `PhotonSiteFrameExtensionContext` (type, line 969) — document, resources, pageSettings, site, mode, isAdmin, currentRoute

Also exported as: `createPhotonPublicSiteFrameExtension` [photon/src/helpers/public-site-frame-extensions.ts:5](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/public-site-frame-extensions.ts#L5)

---

## 2. Call Sites of `createPhotonSiteFrameExtension`

### Auth Package
**File:** [/home/user/rx/pkg/npm/auth-foundation/auth-photon/src/sdk.ts:9-81](file:///home/user/rx/pkg/npm/auth-foundation/auth-photon/src/sdk.ts#L9)
- **Extension ID:** `"auth"`
- **Slots:** Header actions (auth:login action) + footer navigation (Account column with Sign in / My account links)
- **Features:** kind="auth", interaction-driven, authenticatedLabel/Href variants

### Commerce Package
**File:** [/home/user/rx/pkg/npm/commerce-foundation/commerce-photon/src/sdk.ts:89-152](file:///home/user/rx/pkg/npm/commerce-foundation/commerce-photon/src/sdk.ts#L89)
- **Extension ID:** `"commerce"`
- **Slots:** Header prominent (Catalog link) + Header actions (Cart action with custom component) + footer navigation (Shop column)
- **Features:** Custom component `CommerceHeaderCartAction`, isVisible predicate, order-based sorting

### Marketplaces Kit
**File:** [/home/user/rx/pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/sdk.ts:29-95](file:///home/user/rx/pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/sdk.ts#L29)
- **Extension ID:** `"marketplaces"`
- **Slots:** Header utility (About, Reviews, Payment, Contacts) + footer navigation (Catalog column)
- **Features:** Simple link registration, no custom components

### Publication Package
**File:** [/home/user/rx/pkg/npm/publication-foundation/publication-photon/src/sdk.ts:6-56](file:///home/user/rx/pkg/npm/publication-foundation/publication-photon/src/sdk.ts#L6)
- **Extension ID:** `"publication"`
- **Slots:** Header utility (Blog, News) + footer navigation (Publication column)
- **Features:** Simple link registration

---

## 3. Site-Frame Consumption & Resolution

### Extension Resolution
[/home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/site-frame-extensions.ts:61-72](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/site-frame-extensions.ts#L61)
- `resolvePhotonSiteFrameExtensions()` — filters by enabled flag, applies disabled list, sorts by order

### Header Item Collection
[/home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/site-frame-extensions.ts:85-127](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/site-frame-extensions.ts#L85)
- `collectPhotonHeaderExtensionItems()` — iterates extensions by slot, filters via isEnabled/isVisible, sorts links & actions

### Footer Item Collection
[/home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/site-frame-extensions.ts:129-187](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/site-frame-extensions.ts#L129)
- `collectPhotonFooterExtensionItems()` — same pattern for footer slots (navigation, legal), handles navigation columns

### Header Block Consumption
[/home/user/rx/pkg/npm/photon-foundation/photon/src/modules/system/site/site-header-shell-public-definition.tsx:74-144](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/modules/system/site/site-header-shell-public-definition.tsx#L74)
- `resolveSiteHeaderInteractionSlots()` — calls `collectPhotonPublicHeaderExtensionItems()` to populate slots
- Uses `disabledExtensionIds`, `disabledExtensionItemIds` props

### Footer Block Consumption
[/home/user/rx/pkg/npm/photon-foundation/photon/src/modules/system/site/site-footer-shell-public-definition.tsx:1-53](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/modules/system/site/site-footer-shell-public-definition.tsx#L1)
- Calls `collectPhotonPublicFooterExtensionItems()` to render navigation columns & legal links

---

## 4. Marketplaces Kit Duplicate Fields

### Header Block
**File:** [/home/user/rx/pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/templates/dve-palochki/blocks/header.tsx](file:///home/user/rx/pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/templates/dve-palochki/blocks/header.tsx)
- Line 21-24: `accountLabel`, `accountHref`, `cartLabel`, `cartHref` (HeaderProps type)
- Line 31-35: `supportLinks` repeater (id, label, href array)
- **Used in render:** lines 79-93 (support links loop), 89-92 (account link)

### Footer Block
**File:** [/home/user/rx/pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/templates/dve-palochki/blocks/footer.tsx:22](file:///home/user/rx/pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/templates/dve-palochki/blocks/footer.tsx#L22)
- `legalLinks` repeater (FooterProps type, line 22) — id, label, href
- **Used in render:** lines 116-125 (legal links loop in footer bottom)

### Mobile Bottom Bar Block
**File:** [/home/user/rx/pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/templates/dve-palochki/blocks/mobile-bottom-bar.tsx:17-18](file:///home/user/rx/pkg/npm/marketplaces-foundation/photon-marketplaces-kit/src/templates/dve-palochki/blocks/mobile-bottom-bar.tsx#L17)
- `items` repeater (MobileBottomBarProps) — id, label, href, icon
- **Used in render:** lines 44-55 (map & render items)
- **Inspector schema:** lines 74-99 (repeater definition)

---

## 5. Module Entry Points

### Auth Module
**File:** [/home/user/rx/pkg/npm/auth-foundation/auth-photon/src/app.ts:38-110](file:///home/user/rx/pkg/npm/auth-foundation/auth-photon/src/app.ts#L38)
```typescript
export const createAuthPhotonAppModule = (
  options?: CreateAuthPhotonAppModuleOptions
): PhotonAppModule => {
  name: "auth-photon",
  packagedDocuments: { documents, accountDocument },
  client: { authDialogs, requestAuthActions },
  server: { publicPageAccessGuards },
}
```

### Commerce Module
**File:** [/home/user/rx/pkg/npm/commerce-foundation/commerce-photon/src/app.ts:28-75](file:///home/user/rx/pkg/npm/commerce-foundation/commerce-photon/src/app.ts#L28)
```typescript
export const createCommercePhotonAppModule = (
  options?: CreateCommercePhotonAppModuleOptions
): PhotonAppModule => {
  name: "commerce-photon",
  services: { http },
  packagedDocuments: { documents },
  profileSources: { presets, templates },
  profileTreeResolvers: [...]
}
```

### Composition
**File:** [/home/user/ws/apps/photon/demo/nextjs/src/application/photon/runtime/app.ts:46-68](file:///home/user/ws/apps/photon/demo/nextjs/src/application/photon/runtime/app.ts#L46)
```typescript
export const photonApp = createPhotonApp({
  modules: [
    createAuthPhotonAppModule(),
    createCommercePhotonAppModule(),
    projectDemoPhotonModule,
  ],
});
```

---

## 6. Inspector Field-Renderer Registry

**Current field types:** [/home/user/rx/pkg/npm/photon-foundation/photon/src/forms/types.ts:5-14](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/forms/types.ts#L5)
```typescript
type PhotonFormFieldType =
  | "text" | "email" | "phone" | "number" | "textarea"
  | "select" | "checkbox" | "date" | "hidden";
```

**Block definition field kinds:** [/home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/document.ts](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/helpers/document.ts) (referenced in site-header-shell-public-definition.tsx:146-240, site-footer-shell-public-definition.tsx:55-280)

- `text`, `textarea`, `url`, `image`, `select`, `repeater`, `toggle`, `date`
- Inspector schema: `kind` (field type), `label`, `localization` ("shared" | "localized"), `group`

**To add for contributions:** Need new types `"order"` and `"contribution-list"` to PhotonFieldKind enum.

---

## 7. IDB Draft Layer for Block Props

**Draft entry point location:** Not yet explicitly mapped in current codebase. Drafts are managed through the Photon studio/editor context. Block props revisions are managed via:
- [PhotonProvider context](file:///home/user/rx/pkg/npm/photon-foundation/photon/src/context/photon-public-context.tsx) (initialDocument, initialResources)
- Editor/preview mode detection: `PhotonPublicPage` prop `isAdmin` + `initialMode: "preview"` (line 309 in public.tsx)

**Publish flow:** Integration point not yet visible; will need to trace through photon-nextjs `createPhotonApp` → studio context → revision serialization.

---

## 8. Profile Type Definition

**No explicit Profile type definition found in current photon core.** The profile is domain-layer (inside next-data-flow or workspace service). Where to add `contributionOverrides`:
- Profile object structure is likely in demo app's data layer or photon-nextjs workspace resolver
- Needs: `contributionOverrides: { [scope: string]: { [contributionId: string]: ContributionOverride } }`

**Marker location for future search:**
- [/home/user/ws/apps/photon/demo/nextjs/src/application/demo/profile-tree.ts](file:///home/user/ws/apps/photon/demo/nextjs/src/application/demo/profile-tree.ts) (profile templates)
- Auth/Commerce profile tree builders in `auth-foundation` and `commerce-foundation`

---

## Summary

**Phase A scope (delete after migration):**
- `createPhotonSiteFrameExtension` factory [site-frame-extensions.ts:53-55]
- `resolvePhotonSiteFrameExtensions`, `collectPhotonHeaderExtensionItems`, `collectPhotonFooterExtensionItems` functions
- Related types: `PhotonSiteFrameExtension`, `PhotonSiteFrameActionItem`, `PhotonSiteFrameLinkItem`, `PhotonSiteFrameNavigationColumn`

**Phase B scope (migrate packages):**
- 4 call sites: [auth-photon/sdk.ts:9], [commerce-photon/sdk.ts:89], [photon-marketplaces-kit/sdk.ts:29], [publication-photon/sdk.ts:6]
- All site-frame extension props need redeclaration as contribution defaults (id, slot, defaults, configurable, isAvailable, component)

**Phase D scope (remove duplicates from kit blocks):**
- Header: `accountLabel`, `accountHref`, `cartLabel`, `cartHref`, `supportLinks` [header.tsx:21-35]
- Footer: `legalLinks` repeater [footer.tsx:22]
- Mobile-bottom-bar: `items` repeater [mobile-bottom-bar.tsx:17-18]

**Blockers:** Need Profile type definition location + IDB draft layer integration point before implementing contribution overrides store.
