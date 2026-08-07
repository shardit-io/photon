# FL-005: Event Sourcing Append & Subscription Projector

**Serves:** [[UC-002]]  
**Constrained by:** [[D-004]]

## Summary
Execution flow persisting domain events to the `ES_EVENT` database table and executing single-checkpoint projection updates.

## Files Touched
- [new/kotlin/platform-eventsourcing](file:///home/user/ws/apps/photon/new/kotlin/platform-eventsourcing)

## Execution Steps
1. Domain command handler produces a collection of domain events.
2. Event store appends events to `ES_EVENT` table (`AGGREGATE_ID`, `VERSION`, `EVENT_TYPE`, `JSON_DATA`), verifying aggregate version sequence.
3. Event subscription listener polls newly appended events.
4. Asynchronous projectors process event batch and update read model projection tables.
5. Projector updates single-checkpoint position in subscription tracking table atomically.
