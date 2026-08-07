# D-004: Event-Sourcing Engine & ES_EVENT Schema

**Status:** Accepted  
**Constrains:** [[UC-002]], [[FL-005]]

## Context
Photon v2 replaces the custom PHP event sourcing library with a native Kotlin Spring-backed event sourcing engine (`platform-eventsourcing`).

## Decision
1. **ES_EVENT Database Schema**:
   - Table columns: `ID`, `TRANSACTION_ID`, `AGGREGATE_ID`, `VERSION`, `EVENT_TYPE`, `JSON_VERSION`, `JSON_DATA`.
   - Sequential version check per aggregate enforces optimistic locking and stream integrity.
2. **Single-Checkpoint Subscription Model**:
   - Asynchronous projection handlers subscribe to the event stream using a single-checkpoint subscription tracking table.
   - Projector handlers advance the checkpoint atomically in the same database transaction as the projection view updates.

## Consequences
- Clean, fast, native Kotlin event persistence and stream projection.
- Strict sequential version enforcement prevents out-of-order event append vulnerabilities.
