# D-004: Single-Tenant V1 & Package Workspace Mirror

**Status:** Accepted (ADR-0002 baseline)  
**Constrains:** [[UC-001]], [[FL-001]]  
**Proven by:** `demo/laravel/tests/Feature/Tenant/SingleTenantTest.php`

## Context
Multi-tenancy infrastructure adds operational complexity (schema routing, database connection isolation, tenant context middleware). V1 was designed as a single-tenant framework stand to establish core editing contracts first.

## Decision
1. **Single-Tenant Infrastructure in V1**:
   - V1 operates strictly as a single-tenant application host.
   - Dynamic tenant context resolution is postponed to v2.
2. **Local Package Mirror Architecture**:
   - `demo/pkg` and `tests/pkg` symlink directly to `/home/user/rx/pkg` workspace.
   - All `@init/*` dependencies use `file:` package references to enable zero-publish local development cycles.

## Consequences
- Simplified database schema and configuration during v1 foundation building.
- Package source edits require explicit build and sync cycles (`pnpm build` in package directory + syncing built `dist` files).
