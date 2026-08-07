# D-001: Multi-Tenant Database-per-Tenant Architecture

**Status:** Accepted  
**Constrains:** [[UC-001]], [[FL-001]], [[FL-002]]

## Context
Photon v2 replaces single-tenant implicit database isolation with an explicit database-per-tenant multi-tenant topology.

## Decision
1. **Physical Isolation**:
   - Each provisioned tenant maintains its own isolated database instance/schema.
   - The control plane database manages tenant domain mappings, active database connection metadata, and platform-wide configurations.
2. **Flyway Migration Isolation**:
   - Platform startup applies control-plane Flyway baselines.
   - Tenant database provisioning runs separate per-tenant Flyway migration lines.

## Consequences
- Guaranteed tenant data isolation at the storage tier.
- Prevents cross-tenant query contamination by construction.
