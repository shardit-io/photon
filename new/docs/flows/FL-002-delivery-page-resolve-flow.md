# FL-002: Delivery Page Resolve Flow

**Serves:** [[UC-001]]  
**Constrained by:** [[D-001]], [[D-002]]

## Summary
Execution flow for HTTP page resolution, host-tenant context binding, routing datasource selection, and delivery artifact retrieval.

## Files Touched
- [new/kotlin/platform-tenancy/src/main/kotlin/com/photon/tenancy/internal/TenantResolver.kt](file:///home/user/ws/apps/photon/new/kotlin/platform-tenancy/src/main/kotlin/com/photon/tenancy/internal/TenantResolver.kt)
- [new/kotlin/modules/public-delivery/src/main/kotlin/com/photon/delivery/web/DeliveryControllers.kt](file:///home/user/ws/apps/photon/new/kotlin/modules/public-delivery/src/main/kotlin/com/photon/delivery/web/DeliveryControllers.kt)
- [new/frontend/apps/web/app/[locale]/[[...path]]/page.tsx](file:///home/user/ws/apps/photon/new/frontend/apps/web/app/[locale]/[[...path]]/page.tsx)

## Execution Steps
1. HTTP GET request reaches Spring web perimeter (`/api/photon/v1/delivery/pages/resolve?path=/`).
2. `TenantResolver.kt` extracts request `Host` header and looks up tenant in control plane map.
3. If host is missing/unmapped, request fails closed (HTTP 404).
4. Upon match, binds tenant context, causing routing DataSource to select target tenant database.
5. `DeliveryControllers.kt` fetches pre-compiled release delivery artifact for requested route path and returns JSON payload to Next.js page renderer (`page.tsx`).
