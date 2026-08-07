# Runbook — Schema Evolution

Photon has three normal schema-evolution paths. Pick one deliberately:

1. `schemaVersion()` + `UpcasterRegistry` for payload-only changes on one stored `event_type`.
2. A new stored `<EventName>V2` event class for semantic breaks or persisted-contract breaks that upcasters cannot safely express.
3. A correction event for historical facts that were wrong when written.

The event log is immutable. Do not edit `photon_events`, do not downcast, and do
not use upcasters to rewrite historical truth.

## Non-negotiables

- `event_type` is a persisted storage contract. `EventTypeRegistry::register()`
  is a registration/lookup surface, not a seamless in-place rename mechanism
  for rows that were already written.
- `Serializer::fromArray()` enforces both `event_type` and
  `schema_version`. A row that resolves to the wrong class or version fails
  fast instead of being guessed into shape.
- `Projector` dispatch is lenient. If writers start emitting
  `EventNameV2` before read models implement `applyEventNameV2()`, the write
  succeeds and the projector silently skips the event.
- Correction history is append-only. Use `CorrectionEvent` plus
  `EventMetadata(isCorrection: true, correctsEventId: ...)`; never patch old
  rows in place.

## Decision Table

| Change | Use | Why | Follow-up |
| --- | --- | --- | --- |
| Add, rename, remove, or retype payload fields while the event still means the same business fact | `schemaVersion()` + `UpcasterRegistry::register()` | One stored `event_type`; older payloads can be normalized at read time | Add single-hop upcasters and keep `EventStore` as the only reader |
| Restructure payload shape in a way that still preserves the same event meaning | `schemaVersion()` + `UpcasterRegistry::register()` | This is still payload drift, not a new historical fact | Test every hop; fail fast on missing links |
| Change the event's business meaning, unit, invariant, or interpretation | New `<EventName>V2` class | Old rows must keep their original meaning; an upcaster must not pretend the past meant something else | Keep V1 readable, add dual projector coverage, cut writers over only after read models are ready |
| Rename the persisted event type / FQCN or otherwise change the stored envelope contract | New `<EventName>V2` class or an explicit migration plan | Aliasing does not rewrite stored envelopes; strict serializer checks make unsafe renames surface at read time | Do not flip existing rows in place as a shortcut |
| Historical row was wrong when written | Correction event | The past is wrong, not merely old | Append `<Something>Corrected` (or another `CorrectionEvent`) and link it to the original event id |
| Backfill legacy data from a pre-Photon source | Legacy-import convention | This is migration/import policy, not normal upcasting | Forward reference: the dedicated legacy-import slice lands after this runbook |

## Path 1: Payload-Only Evolution

Use this path when the stored `event_type` stays the same and the event still
represents the same business fact.

1. Bump `Event::schemaVersion()` on the event class.
2. Add a single-hop `Upcaster` that rewrites payload version `N` to `N+1`.
3. Register it with `UpcasterRegistry::register($eventType, $fromVersion, $upcaster)`.
4. Keep reading through `EventStore`; do not query `photon_events.payload`
   directly.
5. Test the hop and the read path.

Current fail-fast behavior:

- Missing hop: `MissingUpcasterException::forHop(...)`
- Stored newer than code: `MissingUpcasterException::downcastForbidden(...)`
- Duplicate slot claim: `DuplicateUpcasterException::forSlot(...)`

The existing cookbook for this path is
`docs/cookbook/schema-evolution-day-one.md`.

## Path 2: Versioned Event Types (`<EventName>V2`)

Use a new stored event type when a payload upcaster would need to change what
the event means, not just how it is shaped.

Typical triggers:

- `amount` used to mean dollars and now means cents
- a status transition now carries different lifecycle semantics
- the old event class/FQCN cannot stay the persisted contract
- the new event requires different projector logic, not just different field names

Rules:

1. Create a new event class named `<EventName>V2`.
2. Register both the legacy class and the V2 class in `EventTypeRegistry`.
3. Audit every projector/read model that handles the old event and add
   `apply<EventName>V2()` where needed.
4. Switch writers to V2 only after projectors can consume both versions.
5. Keep V1 readable until old rows are no longer needed operationally.

Concrete authoring steps live in
`docs/cookbook/versioned-events-v2.md`.

## Path 3: Correction-Based Historical Repair

Use this path when the historical fact was wrong when it entered the log.

Pattern:

```php
$store->append(
    (new ProductPriceCorrected(productId: $productId, priceCents: 1099))
        ->withMetadata(new EventMetadata(
            isCorrection: true,
            correctsEventId: $badEventId,
        )),
    aggregateType: 'product',
    aggregateId: $productId,
    expectedAggregateVersion: 7,
);
```

Operational consequences already implemented in Photon:

- `CorrectionEvent` does not increment aggregate version.
- Parallel writers holding the pre-correction expected version do not get a
  false `ConcurrencyException` from the correction alone.
- Snapshot state is invalidated from the corrected point forward when the
  corrected event belongs to the same aggregate.
- Audit consumers can follow `metadata.corrects_event_id` back to the original row.

Do not use this path for ordinary payload refactors. It is for wrong facts, not
for older-but-valid facts.

## Historical Migration And Legacy Import

Large historical migrations are not solved by editing `photon_events` or by
teaching an upcaster to invent new business history. When the source data is
legacy and Photon is being adopted after the fact, treat that as a dedicated
legacy-import flow. This runbook only classifies the case; the concrete
`LegacyDataImported` convention is a later slice.

## Recovery Guide

If readers fail after a schema change, classify the failure before you touch
production data:

- Unknown `event_type`: the class was never registered, the persisted type was
  renamed unsafely, or the reader code no longer includes the legacy class.
- `SchemaVersionMismatchException` or `MissingUpcasterException`: you chose the
  payload-evolution path but did not ship a full hop chain to the current code.
- Newer-than-code rows: V2 writers were deployed ahead of one or more readers.
  Photon does not downcast. Redeploy compatible readers or stop the writer
  rollout.
- Silent read-model drift: check projector coverage for both V1 and V2 handler
  methods. `Projector` no-ops when the matching `apply...` method is absent.

## Replay And Rebuild Boundary

Some schema changes require replaying or rebuilding projections after the code
change lands, especially when read models need new handler coverage or derived
data must be recalculated from historical events. This runbook tells you when
that consequence exists; the blue-green rebuild mechanics belong to the next
slice and are not defined here.
