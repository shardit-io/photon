# Cookbook — Legacy Data Import

Use a concrete `<Aggregate>LegacyImported` event when Photon is absorbing
history from a pre-Photon table, audit log, or revision store.

This is a migration convention, not a general schema-evolution path. Imported
rows are synthetic history: they preserve where the legacy record came from,
when it was imported, and which original row produced it.

## The Contract

- Concrete events extend `Init\Photon\VersionedState\Migration\LegacyDataImportedEvent`.
- Imported events therefore implement the shared
  `Init\Photon\VersionedState\Migration\IsLegacyImported` marker.
- Import metadata lives in `EventMetadata`, not in the payload:
  - `legacy_source`
  - `imported_at`
  - `original_record_id`
  - `is_legacy = true`
- Legacy-import events bypass the upcaster registry on read.
- Legacy-import events are written with the current `schema_version` at import
  time.
- Audit/history consumers separate synthetic migration history with
  `metadata->is_legacy = true`.

## When To Use This

Use `<Aggregate>LegacyImported` when all of the following are true:

- the source of truth existed before Photon event sourcing
- you are backfilling that history into `photon_events`
- the imported event is meant to say "this record was imported", not "a user
  just performed this action in Photon"

Do not fake this with `<Aggregate>Created`. Imported history must remain
distinguishable from real user-generated history.

## Authoring Pattern

```php
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;

final class SettingsLegacyImported extends LegacyDataImportedEvent
{
    public function __construct(
        public readonly string $settingsId,
        public readonly array $importedState,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
```

Append it through the normal `EventStore` API:

```php
$causation->withCorrelation($correlationId, fn () =>
    $causation->withCommand($commandId, function () use ($eventStore, $row, $settingsId, $importedAt): void {
        $eventStore->append(
            new SettingsLegacyImported(
                settingsId: $settingsId,
                importedState: $row,
                metadata: new EventMetadata(
                    legacySource: 'photon_site_settings',
                    importedAt: $importedAt,
                    originalRecordId: (string) $row['id'],
                    isLegacy: true,
                ),
            ),
            aggregateType: 'settings',
            aggregateId: $settingsId,
            expectedAggregateVersion: 0,
        );
    }, actor: 'migration:settings')
);
```

The read side does not change:

```php
$stream = iterator_to_array($eventStore->loadStream('settings', $settingsId));
$batch = iterator_to_array($eventStore->loadByOperation($operationId));
```

## Audit Separation

Until a dedicated audit UI slice lands, the contract is metadata-driven:

```php
$legacyRows = DB::table(EventStore::TABLE)
    ->where('aggregate_type', 'settings')
    ->where('metadata->is_legacy', true)
    ->orderByDesc('aggregate_version')
    ->get();
```

This filter separates synthetic imported history from real Photon history.

## Decision Table

| Situation | Use |
| --- | --- |
| Legacy row from a pre-Photon source must appear in the event log | `<Aggregate>LegacyImported` |
| Same event type, same business meaning, payload shape changed | `schemaVersion()` + upcaster |
| Event meaning changed for new writes | `<EventName>V2` |
| Historical fact in the log was wrong | `CorrectionEvent` |

## Downstream Migration Slices

The next migration slices should follow this convention directly:

- Settings: `SettingsLegacyImported`
- Commerce catalog: `ProductLegacyImported`
- Pages: `PageLegacyImported`
- Profile DAG: `ProfileSnapshotImported`, `ProfileBranchImported`,
  `ProfileAuditImported`

Each of those slices owns its payload shape and registration. This cookbook
only defines the shared event category and metadata contract.
