# D-002: Host-Based Tenant Resolution & Security Policy

**Status:** Accepted  
**Constrains:** [[UC-001]], [[UC-003]], [[FL-002]]

## Context
In production perimeter environments, request routing must resolve tenant context safely without relying on user-controlled request parameters or header spoofs.

## Decision
1. **Host Perimeter Resolution**:
   - `HostTenantResolver` inspects incoming HTTP request `Host` (or `X-Forwarded-Host`) header against the control plane `tenant_domain` map.
   - **Fail-Closed**: Unbound host domains fail immediately with HTTP 404/403. There are no fallback default tenants or subdomain heuristics.
2. **Deny-by-Default HostAuthorizationPolicy**:
   - Every domain write command passes through `CommandGateway` enforced by `HostAuthorizationPolicy`.
   - Permits `SERVICE` actors (hardened JWT client credentials) and matching-tenant admin/editor actors. Denies all unauthenticated or mismatched tenant writes.

## Consequences
- Dev environment runs exact prod tenancy perimeter semantics (`photon.ln`, `api.photon.ln`, `studio.photon.ln`).
- Zero Auth bypasses or loose dev-only routes.
