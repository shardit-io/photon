# AI index

A minimal bounded-context map for agents new to the repo. Read this before
running broad `find`/`grep` sessions — most "where is X" questions answer here.

This file mirrors `CLAUDE.md` but is structured by bounded context rather than
by toolchain. Update it when bounded contexts move.

## Bounded contexts

### `photon-foundation` (core framework)
- Code: `pkg/php/photon-foundation/photon/src/`
- npm: `pkg/npm/photon-foundation/{photon,photon-nextjs,photon-base-kit}/`
- ADRs: `pkg/php/photon-foundation/photon/docs/adr/0001..0016`
- Owns: event store, projectors, sagas, ReplayContext, ReadOnlyProjection,
  CommandBus, Temporal driver, Profile aggregate (ES), branch projection
  reader/writer contracts, Pages/Documents,
  Releases, Operations, Site, Workspace, ResourceMutationCoordinator.
- Versioned-state Studio boundary: `@init/photon` owns generic runtime module
  contracts and `definePhotonVersionedStateModule()`;
  `@init/photon-nextjs/versioned-state` owns generic Studio surfaces, URL lens
  helpers, schemas, hooks, and the injected Laravel transport adapter. Concrete
  publication/commerce/auth semantics must not be imported by the Next adapter.
  Laravel endpoints for document history, preview, restore, releases, stale
  drafts, and operations live under the Photon package API.
- Studio presence boundary: `DocumentBody` CRDT/presence stays separate from
  metadata optimistic concurrency. Browser collaboration uses BroadcastChannel
  as the local fast path plus Laravel `PresenceTracker` HTTP heartbeat for
  participant `target/cursor` awareness; no WebSocket/SSE transport is assumed.
- Profile v1 runtime boundary: `WebsiteProfileManager`, workspace/dashboard
  controllers, history, profile lists, and branch mutation paths read from
  `ProfileView`, `ProfileRevisionView`, and `ProfileBranchProjectionReader`
  only. `WebsiteProfile`, `WebsiteProfileRevision`, legacy profile tables, and
  imported-branch event readers are migration/audit tooling only; the operator
  bridge remains `profile:import-legacy --audit-and-swap` and refuses fresh
  projection-backed installs before interpreting branch projection rows as
  legacy DAG input.

### `demo/laravel` (stand host adapters)
- Code: `demo/laravel/app/`
- Owns: application wiring for the stand host. Live profile/workspace
  orchestration stays in `Init\Photon\Profiles\Services\WebsiteProfileManager`;
  demo adapters, including `App\Photon\AppPhotonAuthorizer`, use shared
  projection/read-service boundaries rather than raw profile table meaning.

### `publication-foundation`
- Code: `pkg/php/publication-foundation/{publication,publication-vector-indexing}/`
- Owns: Publication aggregate, taxonomy (PublicationTag/PublicationCategory —
  admin-CRUD reference data, see ADR-0014 #8), `PublicationSearchProjector`
  pushing into vector index. Publication Studio command HTTP endpoints live in
  `publication/routes/studio-api.php`; publication-specific versioned-state
  labels/actions/diffs live in `@init/publication-photon`, with a server-safe
  app entrypoint at `@init/publication-photon/app`.

### `commerce-foundation`
- Code: `pkg/php/commerce-foundation/{commerce-catalog,commerce-cart,commerce-order,commerce-stock,commerce-payment}/`
- Owns: CatalogItem (ES), CatalogOption/Variant/Group/PriceRule (admin-CRUD,
  see ADR-0014 #9), Cart/Order (non-ES, see ADR-0014 #2),
  StockLevel/StockMovement (non-ES, see ADR-0014 #1).

### `auth-foundation`
- Code: `pkg/php/auth-foundation/auth/`
- Owns: identity, sessions, auth Filament resources.

### `seo-foundation`
- Code: `pkg/php/seo-foundation/seo/`

### `settings-foundation`
- Code: `pkg/php/settings-foundation/settings/`
- Owns: ES settings via `SettingsView`, deprecated `LocaleSetting` legacy CRUD
  (see ADR-0014 #6).

### `marketplaces-foundation`
- Code: `pkg/php/marketplaces-foundation/`

## Cross-cutting concepts

| Concept                          | Where                                                                                                       |
|----------------------------------|-------------------------------------------------------------------------------------------------------------|
| Event store                      | `photon-foundation/photon/src/VersionedState/EventStore.php`                                                |
| ReplayContext                    | `photon-foundation/photon/src/VersionedState/ReplayContext.php`                                             |
| ReadOnlyProjection trait         | `photon-foundation/photon/src/VersionedState/ReadOnlyProjection.php`                                        |
| Projector base                   | `photon-foundation/photon/src/VersionedState/Projector.php`                                                 |
| AsyncProjector                   | `photon-foundation/photon/src/VersionedState/Async/AsyncProjector.php`                                      |
| Saga primitives                  | `photon-foundation/photon/src/VersionedState/Sagas/`                                                        |
| Staged upload cleanup saga       | `photon-foundation/photon/src/VersionedState/Files/Sagas/CleanupStagedUploadsOnEntityCreationFailure.php`   |
| Batch upload workflow            | `photon-foundation/photon/src/VersionedState/Files/BatchTwoPhaseUploadWorkflow.php`                         |
| Temporal driver + catalog        | `photon-foundation/photon/src/VersionedState/Temporal/`                                                     |
| Operational guards (rebuild)     | `photon-foundation/photon/src/VersionedState/Rebuild/OperationalGuards.php`                                 |
| Code generation (artisan)        | `photon-foundation/photon/src/CodeGeneration/` + `Commands/MakeAggregateCommand.php`                        |
| PhpStan rules                    | `photon-foundation/photon/src/PhpStan/Rules/` + per-package `phpstan.neon`                                  |
| Filament EventSourcedResource    | `photon-foundation/photon/src/Filament/` (extension point for ES-backed admin resources)                    |
| Studio versioned-state transport | `photon-foundation/photon-nextjs/src/versioned-state/transport.ts`                                          |
| Studio versioned-state surfaces  | `photon-foundation/photon-nextjs/src/versioned-state/surfaces.tsx` and `studio-panel.tsx`                   |
| Photon versioned-state HTTP API  | `photon-foundation/photon/routes/api.php` + `src/Http/Controllers/VersionedState/`                          |
| Studio presence heartbeat        | `photon-foundation/photon/src/Pages/Crdt/PresenceTracker.php` + `src/Http/Controllers/UpdatePhotonPagePresenceController.php` |
| Publication Studio command API   | `publication-foundation/publication/routes/studio-api.php` + `src/Http/Studio/PublicationStudioController.php` |

## Non-ES perimeter

See [`pkg/php/photon-foundation/photon/docs/adr/0014-non-es-perimeter.md`](../../pkg/php/photon-foundation/photon/docs/adr/0014-non-es-perimeter.md)
for the authoritative list of aggregates that intentionally stay outside the
event-sourcing boundary in v1, and why.

## Outstanding work

Open issues and architectural decisions are tracked in
[`todo/fix.md`](../../todo/fix.md). The 2026-05-17 deep-audit is preserved in
[`todo/audit.md`](../../todo/audit.md) for context.
