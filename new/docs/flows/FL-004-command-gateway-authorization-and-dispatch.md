# FL-004: Command Gateway Authorization & Dispatch

**Serves:** [[UC-003]]  
**Constrained by:** [[D-002]]

## Summary
Execution flow handling command execution requests, security context resolution, deny-by-default policy checking, and domain command handler dispatch.

## Files Touched
- [new/kotlin/platform-security/src/main/kotlin/com/photon/security/SecurityAutoConfiguration.kt](file:///home/user/ws/apps/photon/new/kotlin/platform-security/src/main/kotlin/com/photon/security/SecurityAutoConfiguration.kt)

## Execution Steps
1. API request or internal actor submits a domain command to `CommandGateway`.
2. Intercepts request and invokes host authorization policy defined in `SecurityAutoConfiguration.kt`.
3. Evaluates security context actor (`SERVICE` or matching-tenant admin/editor).
4. `ActorKind.SERVICE` is validated against JWT client credentials invariants (`service-account-<clientId>`).
5. If policy check passes, dispatches command to target domain command handler; otherwise throws HTTP 403 Forbidden.
