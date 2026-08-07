# Payload-only schema evolution from day one

Photon's event log is **immutable**. You cannot edit, rewrite, or delete a
stored event.

This cookbook is the default path for **payload-only** evolution on a single
stored `event_type`: bump `Event::schemaVersion()` and register an `Upcaster`
that migrates older payloads forward at read time.

It is not the general rulebook for every breaking change:

- If the event's business meaning changes, introduce a new stored
  `<EventName>V2` class instead. See `docs/cookbook/versioned-events-v2.md`.
- If history itself was wrong, append a `CorrectionEvent` instead. See
  `docs/runbook/schema-evolution.md`.

`EventStore::loadStream()` (and the three by-context loaders) consult the
upcaster registry transparently and will throw `MissingUpcasterException` if a
hop is missing.

## When to bump `schemaVersion()`

Bump the version any time a **stored** payload field is added, removed,
renamed, retyped, or restructured while the event still represents the same
business fact.

Concretely:

- **Add** a non-nullable field → bump (the default value the upcaster injects
  is part of the contract).
- **Rename** a field (`name` → `display_name`) → bump.
- **Remove** a field that was previously written → bump (drop it in the
  upcaster so future readers don't see stale keys).
- **Retype** a field (`int` → `string`) → bump.
- **Split or merge** fields (`full_name` → `first_name` + `last_name`) → bump.
- **Change the semantic** ("`amount` is now in cents, not dollars") → stop.
  This is a new stored event type, not a payload-only schema bump.

You do **not** bump for:

- Adding a property to `EventMetadata` (envelope-level, not payload).
- Changing internal aggregate state shape — aggregate state is rebuilt from
  events, not persisted.
- Adding a new event type — that's a new `event_type`, not a new schema
  version of an existing one.

## How to evolve a schema (the four-step recipe)

### 1. Bump the constant

```php
final class ProfileCreated extends Event
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $displayName, // was: $name
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 2; // was: 1
    }
}
```

### 2. Write the upcaster

One class per **single forward hop**. The registry composes hops in order to
reach the current version.

```php
namespace Acme\Profiles\Upcasters;

use Init\Photon\VersionedState\Upcaster;

final class ProfileCreatedV1ToV2 implements Upcaster
{
    public function upcast(array $payload, int $fromVersion): array
    {
        $payload['display_name'] = $payload['name'] ?? '';
        unset($payload['name']);

        return $payload;
    }
}
```

The upcaster operates on the **payload array only**. The envelope
(`event_id`, `metadata`, `aggregate_version`, `recorded_at`, …) is preserved
by `EventStore` byte-for-byte.

### 3. Register the upcaster at boot

In your package's `RootServiceProvider::packageBooted()` (or any boot hook
that runs once per request):

```php
use Init\Photon\VersionedState\UpcasterRegistry;
use Acme\Profiles\Events\ProfileCreated;
use Acme\Profiles\Upcasters\ProfileCreatedV1ToV2;

$registry = $this->app->make(UpcasterRegistry::class);
$registry->register(
    eventType: ProfileCreated::class,
    fromVersion: 1,
    upcaster: new ProfileCreatedV1ToV2(),
);
```

Registration is keyed by `(event_type, fromVersion)`. Registering the same
slot twice raises `DuplicateUpcasterException` at boot — fail fast.

### 4. Test the upcaster

Use `Init\Photon\VersionedState\Testing\UpcasterTestCase`:

```php
uses(\Init\Photon\VersionedState\Testing\UpcasterTestCase::class);

it('renames name -> display_name', function () {
    $this->assertUpcasts(
        upcaster: new ProfileCreatedV1ToV2(),
        fromVersion: 1,
        input: ['name' => 'Ada'],
        expected: ['display_name' => 'Ada'],
    );
});
```

For multi-hop scenarios (V1 → V3), test each hop in isolation — the
registry's chain composition is covered by the framework's own tests.

## What `EventStore` does on read

For every row hydrated by `loadStream` / `loadByRelease` / `loadByOperation` /
`loadByCorrelation`:

1. Look up the FQCN via `EventTypeRegistry::classFor($row->event_type)`.
2. Read the target version: `$eventClass::schemaVersion()`.
3. If `row.schema_version === target` → no upcaster lookup, payload is used as-is.
4. Otherwise call `UpcasterRegistry::upcast($eventType, $payload, $stored, $target)`,
   which composes registered single hops in order.
5. Hand the upcasted payload + the original envelope (with `schema_version`
   re-stamped to `target`) to `Serializer::fromArray`.

`metadata`, `aggregate_version`, `recorded_at`, `event_id` are never touched.

## Failure modes (fail-fast)

- **Missing hop.** `MissingUpcasterException::forHop($eventType, $from, $to)` —
  raised at read time, naming the exact event_type and missing slot. Add the
  upcaster, redeploy, retry the read.
- **Stored newer than code.** `MissingUpcasterException::downcastForbidden(...)` —
  raised when `row.schema_version > target`. Photon does **not** downcast.
  Either deploy the newer code or replay the older log against an older
  build. There is no third option.
- **Duplicate registration.** `DuplicateUpcasterException::forSlot(...)` —
  raised at boot. Two packages or two boot hooks tried to claim the same
  `(event_type, fromVersion)` slot. Pick one.

## Don'ts

- **Don't** mutate the event class's payload shape without bumping
  `schemaVersion()`. The serializer's strict envelope check will refuse the
  read and you will lose access to your own log.
- **Don't** use this cookbook for semantic breaks or persisted `event_type`
  renames. Use the V2 event path from `docs/cookbook/versioned-events-v2.md`.
- **Don't** edit a stored row to "fix" data. The log is immutable. Issue a
  `CorrectionEvent` instead (see `Init\Photon\VersionedState\CorrectionEvent`
  and `docs/runbook/schema-evolution.md`).
- **Don't** write a downcaster. Photon does not support reading
  newer-than-code events. If you need to roll back, redeploy the older code
  alongside the older log; do not alter the envelope.
- **Don't** chain hops by hand at the call site. Register single hops with
  the registry and let it compose them — that's how transparency at the
  `EventStore` layer is preserved.
- **Don't** read the payload directly out of `photon_events`. Always go
  through `EventStore` so upcasters apply.

## Forward references

- The top-level decision tree now lives in `docs/runbook/schema-evolution.md`.
- `docs/cookbook/versioned-events-v2.md` covers the branch where a new stored
  event type is required.
- Phase 8's `LegacyDataImported` convention covers the one explicit escape
  hatch: bulk-imported legacy data that is exempt from the upcaster chain
  by design.
