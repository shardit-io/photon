# UC-003: Service Actor and Host Authorization

**Primary Actor:** System Service Account / Seed Process  
**Constrained by:** [[D-002]]  
**Serviced by:** [[FL-001]]

## Description
System processes (such as automated tenant seed runners and background job orchestrators) execute domain write commands safely through the production authorization gateway.

## Preconditions
- Service process presents valid client credentials JWT token.

## Main Success Scenario
1. System process issues a write command via the command gateway.
2. Gateway policy evaluates security context identity.
3. Identity mapper verifies service client ID and username invariants (via [[FL-001]]).
4. Upon successful policy evaluation, execution proceeds to database write routines.

## What Must Hold
- Interactive user tokens MUST NOT escalate to service account privileges.
- Unauthenticated or tenant-mismatched writes MUST be rejected by default.
