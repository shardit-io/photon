# Cookbook — Versioned Events V2

Use `<EventName>V2` when a payload upcaster would need to change what an old
event means, not merely how its payload is shaped.

This cookbook covers one branch of `docs/runbook/schema-evolution.md`. If the
change is payload-only, stay on the `schemaVersion()` + upcaster path instead.

## Use V2 When

Choose a new stored event type for changes like:

- semantic unit changes such as dollars → cents
- new invariants or lifecycle meaning
- persisted `event_type` / FQCN renames that cannot leave the old contract in place
- projector logic that must diverge between old and new history

Do **not** use V2 for a simple field add/rename/remove/retype when the old and
new events still mean the same business fact. That remains an upcaster case.

## The Rule

`EventNameV2` is a **new stored `event_type`**. It is not
`EventName::schemaVersion() === 2`.

That distinction matters because Photon already treats `event_type` and
`schema_version` as separate contracts:

- `UpcasterRegistry` migrates payloads only inside one stored `event_type`.
- `Serializer::fromArray()` rejects envelope/class mismatches.
- `Projector` dispatch looks for handler names derived from the concrete event
  class, so `applyEventName()` does not cover `applyEventNameV2()`.

## Rollout Recipe

### 1. Add the new event class

Keep the V1 class in place and create a new V2 class:

```php
final class ProductPriceUpdated extends Event
{
    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class ProductPriceUpdatedV2 extends Event
{
    public static function schemaVersion(): int
    {
        return 1;
    }
}
```

The important part is the class name and stored type, not a schema bump on the
old class.

### 2. Register both types

Both old and new rows must remain readable:

```php
$eventTypes->register(ProductPriceUpdated::class);
$eventTypes->register(ProductPriceUpdatedV2::class);
```

Do not "rename" the old contract by mapping the old persisted type to the new
class as a shortcut. Alias registration can help discovery, but it does not make
an in-place storage-contract rename safe.

### 3. Audit projectors before writer cutover

Any projector or read model that reacts to V1 must be reviewed explicitly:

```php
final class ProductProjector extends Projector
{
    public function applyProductPriceUpdated(ProductPriceUpdated $event): void
    {
        // existing history
    }

    public function applyProductPriceUpdatedV2(ProductPriceUpdatedV2 $event): void
    {
        // new history
    }
}
```

This is mandatory because `Projector` silently skips unknown handlers.

A practical audit command is:

```sh
rg "applyProductPriceUpdated|applyProductPriceUpdatedV2" /home/user/rx/pkg/php /home/user/ws/apps/photon/tests/laravel/tests
```

If only the V1 handler exists, do not switch writers yet.

### 4. Switch writers to V2

After dual read-model coverage is in place, command handlers can start
emitting `EventNameV2` for new writes. Old rows remain as V1 forever unless you
run a separate explicit migration later.

### 5. Decide whether replay/rebuild is needed

If the projector logic for V2 differs materially from V1, plan for projection
replay or rebuild after rollout. This cookbook does not define the blue-green
mechanics; it only makes the dependency explicit.

## What Not To Do

- Do not bump `schemaVersion()` on V1 to hide a semantic break.
- Do not mutate `photon_events.event_type` in place.
- Do not assume `applyEventName()` will catch `EventNameV2`.
- Do not deploy V2 writers ahead of readers that know the V2 class.
- Do not use a correction event when the change is really "new writes must mean
  something else from now on."

## Validation Checklist

Before finishing a V2 rollout, verify:

1. V1 and V2 are both registered in `EventTypeRegistry`.
2. Legacy rows still hydrate under current code.
3. Every relevant projector/read model has explicit V1/V2 coverage or an
   intentional reason to ignore one of them.
4. Writer cutover emits only V2 for new behavior.
5. Any replay/rebuild need is scheduled alongside the rollout.
6. Rollback posture is understood: older readers that do not know the V2 class
   will fail on new rows, so rollback means redeploying compatible readers or
   stopping V2 writers before reverting code.

## Example Split

- `ProfileCreated` gains a new optional display hint, same meaning:
  bump `schemaVersion()` and upcast the payload.
- `ProductPriceUpdated` changes from dollars to cents:
  emit `ProductPriceUpdatedV2` for new writes and keep the old event as old history.
- A specific stored price was just wrong:
  append `ProductPriceCorrected` as a correction event instead of redefining
  what `ProductPriceUpdated` used to mean.
