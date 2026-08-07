# FL-001: Tenant Provisioning & Seed Flow

**Serves:** [[UC-001]], [[UC-003]]  
**Constrained by:** [[D-001]], [[D-002]]

## Summary
Execution flow initializing control plane database, running Flyway tenant migrations, registering domain bindings, and executing tenant seed data.

## Files Touched
- [new/run.sh](file:///home/user/ws/apps/photon/new/run.sh)
- [new/kotlin/platform-tenancy/src/main/kotlin/com/photon/tenancy/TenancyAutoConfiguration.kt](file:///home/user/ws/apps/photon/new/kotlin/platform-tenancy/src/main/kotlin/com/photon/tenancy/TenancyAutoConfiguration.kt)

## Execution Steps
1. `./run.sh` launches PostgreSQL database container and starts Kotlin backend process.
2. Spring Boot application starts, executing control-plane Flyway baseline migration via `TenancyAutoConfiguration.kt`.
3. Seed initializer checks `photon.seed.enabled=true`.
4. Provisions tenant `photon`, creates physical database schema, runs tenant Flyway migrations line.
5. Registers host bindings (`photon.ln`, `api.photon.ln`, `studio.photon.ln`) -> tenant `photon`.
6. Creates default site profile, main branch, home page (`/`), and triggers initial release publish under `SERVICE` actor context.
