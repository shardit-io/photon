# 0014: Non-ES perimeter for Photon v1

**Status:** Accepted
**Date:** 2026-05-17 (updated 2026-05-18)
**Context:** Photon RXA initiative — event-sourcing migration (init-e5a89839578040a5)

Supersedes the repo-level `ADR-0013-non-es-perimeter.md`, which was renumbered to
avoid collision with `0013-release-contents-query.md` in this archive.

---

## Context

The RXA initiative moves core domain models to an event-sourced (ES) architecture: append-only `photon_events`, CommandBus, Projectors, and `ReadOnlyProjection`-guarded read models.

Not every aggregate in the system is a good ES candidate for v1. This ADR names the agreed non-ES perimeter and explains why each stays outside the ES boundary, to prevent scope creep and misidentification by future auditors.

---

## Decision

The following aggregates remain outside the ES perimeter in Photon v1:

### 1. `StockLevel` / `StockMovement` (commerce-stock)

**Why non-ES:** These are high-velocity operational stores written by synchronous user actions (`AdjustStock`, `AllocateStockForOrder`, `ReleaseStock`). `InventoryAdjustedProjector` writes to them as a side-effect projection of inventory events. The write path mixes direct action writes with projector writes — making them a hybrid mutable store, not a pure read model.

**Migration path:** Introduce a dedicated `InventoryAggregate` in v2 to own stock mutations via ES commands. Until then, `InventoryAdjustedProjector` is guarded with `isReplaying()` to skip duplicate writes during replay.

### 2. `Cart` / `Order`

**Why non-ES:** Mutable operational stores for the commerce checkout flow. Order state transitions are fast and frequent; ES overhead would require significant event schema design before adding value.

**Migration path:** Consider `OrderAggregate` with ES commands (`PlaceOrder`, `ConfirmOrder`, `CancelOrder`) in a future commerce ES initiative.

### 3. `Warehouse` (reference data)

**Why non-ES:** Reference data seeded via migrations and admin CRUD. Changes are infrequent and don't require audit trail or replay.

**Migration path:** None planned. Reference data doesn't benefit from ES.

### 4. `photon_workspace_values`

**Why non-ES:** A key-value scratch store used by SiteSettings extensions to persist non-default workspace state. Multiple extensions write to it with opaque JSON payloads. Not a domain aggregate — it's infrastructure for workspace-scoped storage.

**Migration path:** None planned. Stays as a scratch store.

### 5. `ProfileTemplate` / `ProfileTemplateFamily` / `ProfileColorScheme` / `ProfileDesignPreset`

**Why non-ES:** Design system reference data seeded via DB seeders using `DB::table` upserts. These are immutable catalog entries once seeded; no runtime mutations occur through Eloquent.

Guarded with `ReadOnlyProjection` to prevent accidental Eloquent writes from app code.

**Migration path:** None planned. Seeder-owned reference data.

### 6. `LocaleSetting` (settings-foundation)

**Why non-ES:** Legacy CRUD table (`settings_locales`) superseded by the ES settings path (`SettingsView.payload.locales`). When ES settings are active, `LocaleRegistry` reads from `SettingsView` and writes to this table are a runtime no-op.

**Migration path:** Remove once all deployments have migrated to ES settings. The `LocaleSetting` model and `LocaleSettingResource` are annotated `@deprecated`.

### 7. `PhotonSiteSetting`

**Why non-ES:** Status unclear — `SettingsProjector` writes to `settings_views` via `SettingsView` (ES path), not to `photon_site_settings`. This table may be a legacy CRUD surface fully superseded by ES.

**Migration path:** Determine whether any code still reads from `photon_site_settings` before removing. The model is annotated `@deprecated` pending investigation.

### 8. `PublicationTag` / `PublicationCategory` (taxonomy reference data)

**Why non-ES:** Admin-managed taxonomy with low write frequency. Tag/category creation, rename, and deletion happen via Filament resources (`PublicationTagResource`, `PublicationCategoryResource`). The audit demand for taxonomy changes is much lower than for content; an event log per tag would be over-engineering.

**Migration path:** If a taxonomy audit trail becomes a product requirement, introduce a `taxonomy_audit_log` side-table written by the resource via a small command bus shim, before promoting taxonomy to a full ES aggregate.

### 9. `CatalogOption` / `CatalogVariant` / `CatalogOptionGroup` / `CatalogPriceRule` (catalog reference data)

**Why non-ES:** Admin-managed catalog reference data. `CatalogItem` is event-sourced (commands, projector, `CatalogItemResource extends EventSourcedResource`) because it owns the product surface visible to customers. Options/variants/groups/price rules are configuration data administered by ops; ES overhead would require considerable schema design without commensurate audit-trail value.

**Migration path:** Promote to ES only when (a) the data must integrate into an ES-based pricing/checkout flow, or (b) a regulatory audit trail is required. Until then, the resources use plain `Resource` and direct Eloquent writes.

### 10. `PhotonDocument` (profile-workspace document body store)

**Why non-ES:** Write target for the **profile workspace** path. `PhotonDocumentStore::save()` writes directly to `photon_documents` as part of profile draft editing — this is by design (per-profile working state, not the published document body). Spatie MediaLibrary (`InteractsWithMedia`) is used to attach uploads to these workspace documents and is also expected to bypass the command bus.

The published / event-sourced document body lives in `DocumentBodyView` and is written by `DocumentBodyProjector` from `DocumentBodyApplied` events. Profile-workspace `PhotonDocument` writes do **not** flow through that path.

`PhotonDocument` does **not** use the `ReadOnlyProjection` trait — that trait gates writes on `ProjectorContext::isApplying()` and would break the legitimate direct write path in `PhotonDocumentStore::save()`. There is no runtime context-allowlist mechanism on the trait. Enforcement therefore relies on the canonical `vendor/init/photon/phpstan.neon` import: `NoDirectWritesInFilament` owns Filament scopes, `NoDirectWritesAnywhere` owns the remaining non-projector class scopes, and code review covers any intentionally non-ES paths that stay outside those checks.

**Migration path:**
- If two-phase upload (Temporal `TwoPhaseUploadWorkflow` + `StagedFileMutationCoordinator`) is required for profile-workspace media, route media uploads through that saga while keeping `PhotonDocumentStore::save()` on the direct path.
- If the entire profile-workspace document path needs to become event-sourced, fold it into the `DocumentBody` aggregate split (see B-2 in `todo/fix.md`).

### 11. Profile workspace `latest_tree` JSON snapshot

**Why non-ES (snapshot-only):** `ProfileProjector.applyWorkspaceCommitted` writes `json_encode($event->tree)` to `ProfileView.latest_tree` as a denormalised whole-tree snapshot for fast reads. The source of truth is the event stream; the snapshot is a projection convenience.

**Constraint (decided 2026-05-18):** Profile snapshots are intended for site-structure trees (pages, layout, design references). They MUST NOT include catalog data, product lists, or marketplace inventory. Marketplaces with 1000+ SKUs must keep products in a separate aggregate (`CatalogItem`) and reference them by id — never embed in the profile tree.

**Migration path:** None — this is a permanent constraint. Tooling enforcement (a PhpStan rule that flags `Profile*Event::$tree` payloads containing catalog-shaped data) is a future improvement, not a v1 blocker.

---

## Consequences

- Future projector or model code in these packages should still use `ReadOnlyProjection` where applicable.
- PHPStan rules are enforced in all packages via the canonical package `phpstan.neon` import. For direct-write enforcement that means `NoDirectWritesInFilament` owns Filament scopes, `NoDirectWritesAnywhere` owns the rest of the in-class app perimeter, and each offending write still yields one `photon.directWrite` diagnostic.
- This ADR does not block the H-1 initiative (Profile CRUD → ES commands), which is the primary ES migration target for v1.
- Adding a new admin-CRUD model: prefer adding an entry here (with rationale) over silently bypassing ES.
