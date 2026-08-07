# Exhaustive Photon Feature Gap & Architectural Evolution Analysis

A comprehensive audit and prioritized matrix comparing the legacy PHP/Laravel + Next.js stack (`old`) against the new Kotlin/Spring Boot + Next.js stack (`new`).

---

## 1. Architectural Workarounds & Hacks Removed in `new`

| Legacy Hack in `old` | Refactored Architecture in `new` | Business Impact & Justification |
|---|---|---|
| **Scope ID Regex Parsing & Shadow Documents (`ProfileShadowDocument`)** | Native Site Profiles, Branch Models, & Compile-on-Publish Releases | **Removed**: In `old`, workspace pages lacked per-page ES history. `old` used derived shadow documents with `SCOPE_ID_REGEX` (`branch:{uuid}:{branch}`) to avoid collisions. `new` natively compiles site releases into immutable delivery artifacts without regex hacks. |
| **Dynamic On-the-Fly Document Tree Compilation** | Inline **Compile-on-Publish** Delivery Artifacts | **Removed**: `old` compiled JSON document trees on every public read request, causing DB contention. `new` freezes delivery artifacts upon release publish, allowing high-speed static delivery via `/api/photon/v1/delivery/pages/resolve`. |
| **Single-Tenant Path Resolution** | DB-per-Tenant Isolation & **Host-Based Perimeter Resolution** (`HostTenantResolver`) | **Upgraded**: `old` was single-tenant. `new` resolves tenant context from request `Host` (`photon.ln`, `api.photon.ln`) and fails closed (HTTP 404) for unmapped domains, providing true production-parity multi-tenancy in dev. |
| **Hardcoded Package Route Handlers** | `CommandGateway` with Deny-by-Default `HostAuthorizationPolicy` | **Upgraded**: `old` relied on Laravel policy gates. `new` enforces strict deny-by-default host authorization and hardens `ActorKind.SERVICE` client credentials token validation. |

---

## 2. Prioritized Gap Inventory (P0 / P1)

Based on direct synthesis with `SMART_GAPS.md` and `GAPS.md`:

### Tier P0: Load-Bearing Gaps (Core Product Value & Auditability)

#### 1. Rich Event Envelope Metadata & Audit Query Surface
- **Description**: Event envelope fields (`actor`, `causation_id`, `correlation_id`, `operation_id`, bitemporal `effective_at` vs `recorded_at`), plus audit query and compliance export.
- **Old State**: `old` tracked causation and correlation IDs in the event store.
- **New State**: `new/platform-eventsourcing` uses a compact `ES_EVENT` schema (`ID, TRANSACTION_ID, AGGREGATE_ID, VERSION, EVENT_TYPE, JSON_VERSION, JSON_DATA`) without metadata columns.
- **Impact**: Unable to query "who changed X and why" across domain events.

#### 2. Async Projection Poison Event Handling (Dead-Lettering)
- **Description**: Retry with exponential backoff, attempt tracking, and dead-letter queue for failing projector event handlers.
- **Old State**: `old` handled failed projections with retry mechanisms.
- **New State**: `new` subscription checkpoint rolls back on error and retries from the same checkpoint indefinitely, which can stall subscription progress if a poison event occurs.

#### 3. PII Crypto-Shredding & GDPR Eradication
- **Description**: Support for crypto-shredding keys to erase PII from immutable event streams.
- **Old State**: ADR-0005 in `old` documented PII key shredding contracts.
- **New State**: Missing in `new/platform-eventsourcing`.

#### 4. Stale-Draft Conflict Resolution
- **Description**: Field-wise manual merge UI and auto-rebase of non-conflicting document paths during concurrent edits.
- **Old State**: `old` provided draft version conflict detection (409 Conflict) and basic merge guidance.
- **New State**: Missing interactive merge UI in `new/frontend`.

#### 5. Rich Editor Descriptors on Block Fields
- **Description**: Advanced field descriptors (labels, option lists, min/max limits, repeater schemas) attached to block definitions.
- **Old State**: `old/pkg/npm/photon-foundation` shipped full inspector field descriptors.
- **New State**: `new/modules/base-kit` uses basic property schemas without rich inspector metadata.

---

### Tier P1: Real & Scoped Feature Gaps

| # | Domain | Gap Description | Effort | Status in `new` |
|---|---|---|---|---|
| 6 | Content & Versioning | Per-version wall-clock timestamps + time-based (as-of) preview lens | Medium | Absent |
| 7 | Publishing & Delivery | Operation revert / undo mechanism for published releases | Medium | Absent |
| 8 | Media & Storage | Stable, CDN-frontable public URLs for delivered media assets | Medium | Presigned URLs only |
| 9 | Media & Storage | Consume-time ownership / IDOR binding on staged uploads | Small-Med | Absent |
| 10 | SEO | SEO templates interpolating subject fields + extra-fields SPI | Medium | Static meta tags only |
| 11 | Auth & Security | Per-flow auth toggles (disable password reset, self-registration) | Small | Keycloak delegate |
| 12 | Extension Kits | Per-block insert defaults including per-locale localized defaults | Small-Med | Absent |
| 13 | Extension Kits | Admin i18n translation key seam on block catalog | Small | Absent |
| 14 | Event Sourcing | Monthly partitioning, cold storage archival, and dead-branch GC | Large | Absent |

---

## 3. Intentionally Deprecated Verticals (Not Gaps)

The rewrite in `new` deliberately dropped or replaced the following verticals:
- **Commerce Context (`Cart`, `Order`, `StockLevel`)**: Excluded from core CMS framework scope.
- **Marketplaces Context**: Product catalog SKU DAGs dropped in favor of clean site profiles.
- **Sanctum / Spatie Auth**: Replaced with Keycloak OIDC integration.
- **Filament Admin Host**: Replaced with direct Next.js Studio shell.
