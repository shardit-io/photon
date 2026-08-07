# UC-004: Multi-Tenant Provisioning and Seeding

**Primary Actor:** System Administrator / Automated Dev Launcher  
**Constrained by:** [[D-001]], [[D-002]]  
**Serviced by:** [[FL-001]]

## Description
The system provisions a new tenant database schema, applies database migration scripts, registers host domain bindings in the control plane, and populates starter site profiles and default home page releases.

## Preconditions
- Target tenant key and domain hostnames are provided.

## Main Success Scenario
1. Launcher or administrator triggers tenant provisioning (via [[FL-001]]).
2. The control plane provisions an isolated physical database schema for the tenant.
3. Database migration scripts execute per-tenant Flyway baselines.
4. The system registers control plane host domain bindings.
5. The seed process builds default site profiles, adds initial page blocks, and executes the first release publish under service account authority.

## What Must Hold
- Tenant database creation MUST be completely isolated from other tenant schemas.
- Unseeded or partially provisioned tenants MUST NOT accept public traffic.
