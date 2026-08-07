# Filament Plugin Audit For Event-Sourced Projections

This cookbook is the policy for Filament plugins on Photon event-sourced
projections. Projection models are read-side artifacts guarded by
`ReadOnlyProjection`; write behavior must go through commands, not direct model
mutation.

## Compatibility Matrix

| Plugin or pattern | Status | Rule |
| --- | --- | --- |
| Spatie ActivityLog on projection models | Rejected | Unsupported. It writes projection lifecycle changes directly and duplicates audit history that already belongs in the event log. |
| Revision / history plugins on projection models | Rejected | Unsupported. Revision plugins observe and persist model mutations, which conflicts with immutable events as the source of truth. |
| Laravel `SoftDeletes` on event-sourced projections | Rejected | Unsupported. Soft delete mutates the projection row in place and creates a second deletion model outside the command stream. |
| Filament MediaLibrary plugin | Adapted | Allowed only through the staged two-phase upload path already owned by Photon. Upload to staging first, dispatch a command with staged references, then finalize through the file workflow. |
| Permission / role management plugins | Adapted | Allowed only when the UI dispatches explicit commands for permission changes. Plugin-managed direct writes to Eloquent permission models are unsupported on event-sourced resources. |

## Operational Guidance

- Treat Filament resources and relation managers as command adapters. A plugin
  is acceptable only if its write path can be redirected to `DispatchCommand`
  or to a higher-level command wrapper such as `BulkActionDispatcher`.
- Inline editing is fail-closed. If a plugin depends on Filament’s default
  editable column save path, it is unsupported until the column is mapped to an
  explicit `InlineEditCommand`.
- Bulk operations must dispatch one command per selected record. Plugins that
  batch-mutate projection rows directly are unsupported even when the change
  looks reversible.
- Event history lives in the event store. Do not layer projection-level audit,
  revision, or recycle-bin semantics on top of the same record and pretend they
  are equivalent.

## Approved Media Flow

1. Upload the file into staging storage.
2. Pass the staged reference into the command payload.
3. Let Photon finalize or clean up the blob through the two-phase upload
   workflow.

MediaLibrary is acceptable only as a presentation helper around finalized media.
It must not own the authoritative write path for event-sourced entities.

## Approved Permission Flow

1. Collect permission input in Filament.
2. Build a command that expresses the permission mutation.
3. Dispatch through the command bus and project the resulting read model.

If a permission plugin cannot be constrained to that flow, it is unsupported
for Photon event-sourced resources.
