# 0016: DocumentBody v1 no-concurrency aggregate status

**Status:** Implemented for v1 runtime
**Date:** 2026-06-07
**Context:** Photon versioned-state v1, DocumentBody / CRDT payload boundary

---

## Context

ADR-0015 recorded the original decision to defer a separate `DocumentBody`
aggregate. The v1 codebase has since implemented the runtime-safe subset:

- `Init\Photon\Pages\Aggregates\DocumentBody` is a separate aggregate type
  (`document_body`) and implements `NoConcurrencyControl`.
- `EventStore::append()` rejects non-null `expectedAggregateVersion` for
  aggregates that implement `NoConcurrencyControl`.
- `AppendDocumentBodyHandler` appends `DocumentBodyApplied` with
  `expectedAggregateVersion: null`.
- `DocumentBodyApplied` payloads use blob descriptors; legacy inline payloads
  require `photon:document-body:backfill-blob-references` before replay.
- Superseded body snapshots are archived when archive storage is configured;
  otherwise they are retained and a warning is logged instead of silently
  deleting the previous blob.

## Decision

For v1, `DocumentBody` is implemented as a no-concurrency aggregate dedicated
to manual-save body snapshots and blob-reference persistence. It is not a
general real-time collaborative editing protocol.

The supported v1 contract is:

- Metadata and body writes use separate aggregate streams.
- Body writes must never pass optimistic-concurrency expected versions.
- Body event payloads store references/descriptors, not large inline Yjs blobs.
- High-frequency co-editing emitters remain out of scope unless a future plan
  adds the required realtime transport, batching, and operational limits.

## Consequences

- v1 no longer relies on convention alone for the CRDT no-concurrency rule; the
  aggregate marker is enforced by `EventStore`.
- Operators must run the blob-reference backfill before replaying legacy inline
  `DocumentBodyApplied` rows.
- ADR-0015 remains useful historical context for the original risk analysis,
  but this ADR is the current v1 implementation status.
