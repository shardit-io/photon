# D-001: Aggregate Boundaries & Non-ES Perimeter

**Status:** Accepted (ADR-0014 baseline)  
**Constrains:** [[UC-001]], [[UC-004]], [[FL-001]]  
**Proven by:** `demo/laravel/tests/Unit/Document/DocumentAggregateTest.php`

## Context
In v1 of the Laravel architecture, bounded contexts and aggregate boundaries are strictly separated. To prevent database write amplification and event store inflation on high-frequency transactions, several domain entities intentionally stay outside of event sourcing in v1.

## Decision
1. **Event-Sourced Core Aggregates**:
   - `Document` and `Publication` are true event-sourced aggregates for canonical domain state.
   - Aggregate versioning, snapshotting, and event stream appending maintain sequential consistency.
2. **Non-ES Perimeter**:
   - `Cart`, `Order`, `StockLevel`, `PublicationTag`, and `CatalogOption` stay strictly non-ES (direct relational storage).
   - Marketplaces with high product volume (1000+ SKUs) must keep catalog products in separate aggregate tables referenced by ID — never embedded in profile JSON tree snapshots (ADR-0014 #11).
3. **Immutability & Integrity**:
   - Non-ES perimeter tables rely on traditional relational transactions, unique constraints, and SQL schema invariants.

## Consequences
- Prevents unnecessary stream bloat for transient transactional data (e.g., shopping carts).
- Enforces crisp boundary separation between domain content documents and external transactional subsystems.
