# UC-006: Package Interaction Surfaces and Toast Action Dispatch

**Primary Actor:** Website User / Admin  
**Constrained by:** [[D-002]]  
**Serviced by:** [[FL-002]]

## Description
Domain packages register interaction actions (such as auth dialogs, search overlays, and custom notification toasts) which trigger cleanly without hardcoding domain-specific logic into core layout components.

## Preconditions
- Target package is registered in the runtime manifest.

## Main Success Scenario
1. User clicks an interactive trigger slot bound to a package action (e.g. login button or search icon).
2. The runtime resolves the trigger slot binding and evaluates declared package guard constraints (via [[FL-002]]).
3. If guards pass, the main action executes (e.g. opens modal surface or dispatches toast notification).
4. If guards fail, the guard action triggers (e.g. presents authentication prompt).

## What Must Hold
- Core layout components MUST NOT infer auth/search meaning from specific element IDs or package routes.
- Notifications MUST route through the configured toast manager without causing visual layout shifts.
