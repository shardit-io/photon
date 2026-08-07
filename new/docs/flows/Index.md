# Flows Index (new — Kotlin v2 Stack)

Execution flows for `new` mapping runtime processes to source files and symbols.

## Available Flows

| Flow ID | Name | Summary |
|---|---|---|
| [[FL-001]] | [Tenant Provisioning & Seed Flow](file:///home/user/ws/apps/photon/new/docs/flows/FL-001-tenant-provisioning-and-seed-flow.md) | Control plane registration, Flyway tenant migrations, seed runner |
| [[FL-002]] | [Delivery Page Resolve Flow](file:///home/user/ws/apps/photon/new/docs/flows/FL-002-delivery-page-resolve-flow.md) | HostTenantResolver context binding, routing DataSource, public page resolve |
| [[FL-003]] | [Publish Delivery Artifact Compile](file:///home/user/ws/apps/photon/new/docs/flows/FL-003-publish-delivery-artifact-compile.md) | Release publish event, inline delivery compilation, frozen artifact creation |
| [[FL-004]] | [Command Gateway Authorization & Dispatch](file:///home/user/ws/apps/photon/new/docs/flows/FL-004-command-gateway-authorization-and-dispatch.md) | CommandGateway, HostAuthorizationPolicy, security context validation |
| [[FL-005]] | [Event Sourcing Append & Subscription Projector](file:///home/user/ws/apps/photon/new/docs/flows/FL-005-event-sourcing-append-and-subscription-projector.md) | ES_EVENT table persistence, aggregate versioning, projector checkpoint sync |

## Reverse Index: File Path -> Flows

This reverse lookup index maps source code files to the flows that touch them.

| File Path | Related Flows |
|---|---|
| [new/run.sh](file:///home/user/ws/apps/photon/new/run.sh) | [[FL-001]] |
| [new/kotlin/platform-tenancy/src/main/kotlin/com/photon/tenancy/TenancyAutoConfiguration.kt](file:///home/user/ws/apps/photon/new/kotlin/platform-tenancy/src/main/kotlin/com/photon/tenancy/TenancyAutoConfiguration.kt) | [[FL-001]] |
| [new/kotlin/platform-tenancy/src/main/kotlin/com/photon/tenancy/internal/TenantResolver.kt](file:///home/user/ws/apps/photon/new/kotlin/platform-tenancy/src/main/kotlin/com/photon/tenancy/internal/TenantResolver.kt) | [[FL-002]] |
| [new/kotlin/platform-security/src/main/kotlin/com/photon/security/SecurityAutoConfiguration.kt](file:///home/user/ws/apps/photon/new/kotlin/platform-security/src/main/kotlin/com/photon/security/SecurityAutoConfiguration.kt) | [[FL-004]] |
| [new/kotlin/modules/public-delivery/src/main/kotlin/com/photon/delivery/web/DeliveryControllers.kt](file:///home/user/ws/apps/photon/new/kotlin/modules/public-delivery/src/main/kotlin/com/photon/delivery/web/DeliveryControllers.kt) | [[FL-002]], [[FL-003]] |
| [new/kotlin/modules/publishing/src/main/kotlin/com/photon/publishing/PublishingAutoConfiguration.kt](file:///home/user/ws/apps/photon/new/kotlin/modules/publishing/src/main/kotlin/com/photon/publishing/PublishingAutoConfiguration.kt) | [[FL-003]] |
| [new/frontend/apps/web/app/[locale]/[[...path]]/page.tsx](file:///home/user/ws/apps/photon/new/frontend/apps/web/app/[locale]/[[...path]]/page.tsx) | [[FL-002]] |
