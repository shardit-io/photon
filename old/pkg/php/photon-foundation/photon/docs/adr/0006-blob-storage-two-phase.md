# ADR 0006 — Blob storage and two-phase upload pattern

- Status: Accepted
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

Photon manages images, documents, previews, and uploaded media (Filament
forms, MediaLibrary, Publication builder uploads). Binaries do not go
into event payloads — only references. Without a defined upload
protocol, partial failures leave orphaned files or commands referencing
blobs that don't exist yet.

## Decision

### Storage backends

- **Production:** S3 (or S3-compatible: Cloudflare R2). Bucket layout:
  - `staging/` — short-lived ingress, lifecycle TTL 24h.
  - `permanent/` — immutable per version.
- **Dev / CI:** MinIO over the docker compose stack, same bucket
  layout.
- **URL pattern:** `permanent/` blobs use **immutable URLs per
  version** (`<aggregate>/<id>/<version>/<filename>`). A new version
  produces a new URL; old URLs remain valid until the aggregate
  is deleted.
- **CDN prefix** is configured per environment; URLs in events are
  stored **without** CDN prefix (just the storage key) and rendered
  with the prefix at read time.

### Two-phase upload protocol

Every binary-bearing command goes through the same shape, implemented
as a Temporal workflow (ADR 0004):

1. **Stage.** Client uploads to `staging/<random>` via a presigned URL.
   Server emits `FileStaged { staging_key, sha256, size, content_type,
   uploader_id }`.
2. **Command.** Caller invokes the domain command (e.g.
   `CreatePublication`) with `staging_key`. The command validates
   ownership, MIME, size, hash. On success the aggregate emits
   `EntityCreated` (or analog) carrying `staging_key`.
3. **Finalize (workflow).** A Temporal workflow listens for
   `EntityCreated`, copies `staging_key` → `permanent/...`, and emits
   `FileFinalized { permanent_key }`. Projections key on
   `permanent_key`.
4. **Compensation.** If the command fails or the aggregate is rolled
   back (`EntityCreationFailed`), the workflow deletes the staging
   object.

### Orphan cleanup

- `staging/` lifecycle policy deletes objects after 24h regardless.
- A scheduled Temporal workflow (`StagingOrphanSweep`) reconciles
  `FileStaged` events without a matching `FileFinalized` /
  `EntityCreationFailed` after 1h.

### Versioning

- Files attached to versioned aggregates use the aggregate version in
  the permanent key. Replacing a file emits a new `FileFinalized`
  with a new version; **old versions are not deleted** during the
  aggregate's lifetime (history is browsable in revision UI).
- Files attached to mutable surfaces (e.g. profile avatar) use the
  version of the event that last wrote them.

## Consequences

- Every binary write touches Temporal — no shortcut paths.
- Staging bucket growth is bounded by lifecycle policy + the orphan
  sweeper.
- Listing "all blobs of a publication" is answered from projections,
  not S3 listings.

## Alternatives considered

- **Direct upload into permanent bucket, then command** — rejected:
  no place for validation; orphans on validation failure.
- **Embed binaries in event payload** — rejected: blows up event log
  size and replay time.
