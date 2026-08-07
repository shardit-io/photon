# 0017: Profile-workspace pages reconcile onto event sourcing

**Status:** Accepted (rolling out in slices)
**Date:** 2026-06-12
**Context:** Photon RXA initiative A1 — per-page draft/publish/history in the profile builder

Supersedes ADR-0014 item #10 ("`PhotonDocument` profile-workspace document body
store stays non-ES"). Refines ADR-0014 item #11 (profile `latest_tree` snapshot).

---

## Context

ADR-0014 #10 deliberately kept the **profile-workspace** page path outside event
sourcing: `PhotonDocumentStore::save()` writes `photon_documents` directly and the
whole page tree is snapshotted into `ProfileView.latest_tree`. Default-workspace
pages, by contrast, are already event-sourced (`Document` + `DocumentBody`
aggregates → `photon_document_views`), and blog posts (`Publication`) have the
full draft → publish → release lifecycle.

The profile builder is the surface users actually edit. There every page save is
effectively live — no per-page history, no draft/publish gate — and the per-page
History panel never appears (it mounts only when the resolve response carries
`metadataBaseline.documentId`, which the profile path did not emit). The product
goal (A1) is to bring profile-workspace pages to per-page history + the
draft/publish lifecycle, matching `Publication`.

The user approved promoting this path to ES in plan mode ("Reconcile profile→ES").
This ADR records that decision and the **sliced, flag-gated** rollout, so the
non-ES intent recorded in ADR-0014 #10 is not mistaken for the target state.

---

## Decision

Profile-workspace pages reconcile onto the event-sourced `Document` aggregate.
The rollout is gated behind `config('photon.es_profile_pages')` (default **false**;
per-profile opt-in) and lands in additive, independently-verifiable slices.

### Identity

A profile page's ES `Document` has a **derived** identity (no extra mapping
storage) — `Init\Photon\Pages\Support\ProfileShadowDocument`:

- `documentId` = `UUIDv5(NAMESPACE_URL, "photon-profile-doc:{profileId}:{pageKey}")`
  — deterministic and stable across saves and branches.
- The `DocumentView.page_key` and `route` columns are namespaced
  `profile:{profileId}:{pageKey}`. Both columns are globally UNIQUE, and many
  profiles legitimately share a public route (e.g. `/about`); namespacing avoids
  the collision while the **real** route stays in `document_payload`. The shadow
  row is an editing/history projection, not the public routing table — public
  routing for profiles continues through the tree.

### Slices

1. **Additive shadow (done).** A profile page save still writes the tree + body
   exactly as before; in ADDITION (when the flag is on)
   `PhotonPageManager::syncProfileShadowDocument()` mirrors the page **metadata**
   onto the derived-identity `Document` — `CreateDocument` on first touch (which
   provisions the body link so `metadataBaseline` can resolve), `UpdateDocumentMetadata`
   thereafter. The sync is **best-effort** (wrapped, `report()`-ed, swallowed): it
   must never break the live tree save, which has already succeeded. The resolver
   then emits `metadataBaseline.documentId` (+ `scopeId`, `hasServerDraft`,
   `writable=false`) for profile pages, so the studio mounts the per-page History
   panel **read-only** — write lifecycle actions are hidden because the body is
   not yet in ES.
2. **Branch-scoped drafts (foundation done).** A page draft is scoped to
   `(documentId, branchId)` — the single `DocumentView.draft_payload` column
   cannot hold N divergent branch copies, so `photon_document_branch_drafts`
   stores one row per branch scope (`branch:{profileId}:{branchName}`), projected
   by `DocumentProjector` from scope-carrying `DocumentDraftSaved`/`...Discarded`
   events.
3. **Body into ES — write-side reconcile (done).** The persisted page "body" is
   *not* a binary Yjs/CRDT update: it is a flat JSON snapshot
   (`{format:"photon-yjs-snapshot",version:1,root:{order,blocks}}`) that
   `YDocSnapshotter::encodeBlocks($blocks)` produces server-side **byte-for-byte
   identically** to the browser encoder. Only the *delivery channel* was
   client-coupled (`YDocBlobStore::finalize` required a Spatie `TemporaryUpload`).
   So `DocumentBodySnapshotInput::fromServerSnapshot()` + a `finalize()`
   server-snapshot branch (reusing the existing content-addressed
   `persistSnapshotAtKey`) let `syncProfileShadowDocument()` mirror the
   just-saved tree blocks onto the shadow `DocumentBody` aggregate through the
   unchanged command bus / handlers / dedup / archive pipeline — no
   `TemporaryUpload`, no new event, replay-safe, phpstan-clean (`Storage::put` is
   not an Eloquent write). The reconcile runs **after** the tree commit lands
   (so the mirror never holds rejected state), only on the **publish branch**
   (`main` — off-branch edits are drafts and must not overwrite the published
   body; branch-scoped bodies are slice 2's `DocumentBranchDraft` surface), and
   skips the dispatch when the body checksum is unchanged (no blob churn).
   Still write-side only and flag-gated: the **serve** path is unchanged (tree
   stays the body source of truth). This unblocks: an ES body **serve** switch,
   the tree storing page **references** (`{documentId, pinnedVersion}`, refines
   #11), and un-gating the draft body that P2 rejects with 422 — those remain
   later slices.

4. **Body serve switch — guarded tree fallback (done).** Behind
   `config('photon.es_profile_body')` (requires `es_profile_pages`), the resolver
   serves a profile page's body from the shadow `DocumentBody` instead of the
   tree, but **only when** the shadow body is present AND byte-equal to the tree
   body; on any divergence / empty / missing / error it returns the tree body
   unchanged (never a 503). Because ES is served only when byte-identical, the
   public output cannot regress — it exercises the ES read path in production
   ahead of the tree node being cut to a reference.

5. **Tree page reference — write-side (done).** Behind
   `config('photon.es_profile_page_refs')` (requires `es_profile_pages`), every
   profile page save (and `createStaticPage`) additively stamps a body
   **reference** onto the tree node as a *sibling* of the embedded document —
   `['pages'][key]['bodyRef'] = {documentId, bodyAggregateId, bodyRefId,
   pinnedVersion, locale, checksum}` — routed through a new
   `page-ref:{key}` → `['pages',key,'bodyRef']` key segment so it lands in the
   *same* atomic `WorkspaceCommitted` snapshot as the document and survives tree
   normalization (which preserves arbitrary page-node keys). The reference is
   pinned by the body **content checksum** (the enforceable invariant the
   head-only ES read path can verify); `pinnedVersion` carries the shadow
   `Document.aggregate_version` as a forward-compat hint (true historical pins
   are available via the `Reference` `PinnedRevision` binding's aggregate
   replay, not needed until bodies diverge per-branch). No reordering of the
   P4a "mirror after commit" sequence and no new `CommandBus` API were needed —
   the checksum is deterministic from the saved blocks, so the reference is
   computed before the commit while the body still reconciles after it (the two
   checksums match by construction). The embedded body stays **authoritative**;
   the reference is **dormant** (nothing serves from it yet). Gated on BOTH
   flags because the reference points at a shadow that only exists when the
   save-path reconcile runs. This is the durable precondition for cutting the
   node to a reference and reading the body from ES (the embedded-blocks drop +
   ref-aware serve are the next slices); backfilling references onto pages not
   re-saved since the flag flip is slice 7.

6. **Reference-aware serve (done).** Behind the same `es_profile_body` flag, the
   guarded serve (slice 4) is now driven by the tree node's reference when one is
   present: it resolves the shadow by the stored `documentId` and serves the ES
   body only when the stored `DocumentBody` snapshot checksum equals the
   reference's pinned checksum for the current locale. This gate is
   content-addressed and **independent of the embedded tree blocks** — it is
   equivalent to byte-equality because every save re-stamps the reference from
   the same blocks, but it no longer needs the embedded body to decide. A page
   not yet ref-stamped (or one whose reference was cleared) keeps the slice-4
   byte-equality fallback against the embedded body. Output stays byte-identical
   and any mismatch / empty / missing / error falls back to the tree (never a
   503). This is the last step before the embedded-blocks **drop**: once the tree
   node stops carrying blocks, the byte-equality fallback is removed and the
   reference checksum becomes the sole gate.

7. **Reference-stamp backfill (done).** A page saved before the
   `es_profile_page_refs` flag flip carries no `bodyRef` in its tree node, so the
   embedded-blocks drop would orphan it. `PhotonPageManager::backfillProfileReferences($profileId)`
   (exposed via `photon:profile-body:reconcile --with-references`) makes every
   main-branch static page drop-ready: it reconciles the body onto the shadow (so
   the reference points at real content), builds the reference, and stamps it
   onto the tree node when missing or stale — committing a SINGLE tree revision
   per profile carrying all the stamps (none when nothing changed, so re-runs are
   no-ops). Flag-agnostic (operator prep) and idempotent; `--dry-run` reports the
   plan without dispatching, stamping, or committing. This is the gate that must
   run across a profile before its embedded blocks are dropped.

8. **Embedded-blocks drop — serve authority + backfill strip (done).** Behind
   `config('photon.es_profile_tree_refs_only')` (requires `es_profile_pages` +
   `es_profile_body` + `es_profile_page_refs`), the tree node stops carrying an
   embedded body once the shadow holds it. Two safe halves:
   - **Serve.** `maybeServeEsProfileBody` gains a drop branch: when the flag is on
     AND the node's embedded blocks are empty (a stripped/ref-only node), the
     byte-/checksum-equality gate is skipped and the resolvable, non-empty ES body
     is served authoritatively — there is no embedded body left to gate against, so
     the shadow body IS the page and a dropped page renders instead of going blank.
     A still-embedded page (non-empty blocks) keeps the slice-4/6 guarded
     transition untouched; any empty/missing/error still falls back to the tree
     (never a 503).
   - **Backfill strip.** `backfillProfileReferences(..., dropEmbedded: true)`
     (exposed via `photon:profile-body:reconcile --drop-embedded`, which implies
     `--with-references`) physically removes a page's embedded blocks from the tree
     node — but ONLY when `canStripEmbeddedBlocks` confirms the shadow DocumentBody
     already holds a snapshot whose checksum equals the stamped reference for the
     current locale (never strip what ES cannot serve), AND the blocks localize no
     leaf to another locale (a single shared blocks array carries every locale's
     i18n leaves and the shadow reconciles only the current locale, so multi-locale
     pages keep their embedded blocks for a later slice). The strip re-saves the
     document with an empty block list (metadata/SEO stay embedded — only the body
     moves to ES), carried by the same single backfill commit as the stamps.
     Idempotent: a re-run sees the page's blocks already empty → builds no
     reference → `skipped`, leaving the prior reference and the ES body intact.
   The **live save path still embeds** (its strip would race the best-effort
   post-commit body reconcile — a strip-then-reconcile-failure would leave a
   permanently blank page); flipping the live save to ref-only is the next slice.
   Operators run `--drop-embedded` (after `--with-references`) to cut a profile's
   pages over once ES is confirmed authoritative; default off, fully reversible (a
   live edit re-embeds).

9. **Per-draft body — publish core + write-side (done).** Behind
   `config('photon.es_draft_body')` (default off), a page draft can carry its OWN
   body distinct from the published one, so a page genuinely drafts → publishes a
   body change. The serve path (`EventSourcedStaticPageRepository::assemble`)
   resolves the body via `DocumentView.body_ref_id` → `Reference` → `DocumentBody`
   HEAD and **never** consults the body descriptors, so the only model with a
   zero-serve-change is: the draft body is a **separate `DocumentBody` aggregate**,
   and **publish re-points `body_ref` at it** via the existing `DocumentBodyRebound`
   event (whose projector rewrites both `DocumentView.body_aggregate_id` and the
   `Reference` row's target). A draft body is therefore **dark** until publish.
   - **Publish core (P3a).** `DocumentDraftSaved` gained an optional
     `draftBodyAggregateId`; `Document::applyDocumentDraftSaved` pins the draft body
     descriptor to `{current reference, distinct draft aggregate}` when set (else
     copies current — back-compat via `isset`, schemaVersion unchanged).
     `PublishDocumentHandler::maybeReboundDraftBody` appends `DocumentBodyRebound`
     after `DocumentPublished` only when the draft points at a distinct aggregate.
     Flag off / no distinct draft body → no extra event, byte-identical publish.
   - **Write-side un-dark (P3b).** `SaveDocumentDraft` accepts an optional
     `bodySnapshot`; `SaveDocumentDraftHandler` provisions (or REUSES, across
     successive saves — no orphan-per-save) the distinct draft `DocumentBody`
     aggregate and stamps its id onto the event, all in the single CommandBus
     transaction (atomic: a rejected body rolls back the whole draft). The
     page-studio `saveDraft` lifts its `bodySnapshot` 422 **only when the flag is
     on**, accepting the same `{locale, temporaryUploadId}` channel as the
     immediate-save writer; a rejected snapshot maps to 422 (parity with
     `SavePhotonPageController`). The body-append logic is the new
     `DocumentBodyWriter` pure-fabrication, shared by `AppendDocumentBodyHandler`
     and the draft path (DRY).
   - **Abandoned draft-body reclamation (P3c).** Discarding a draft, or a
     metadata-only re-save that drops the draft body, abandons the distinct draft
     `DocumentBody` aggregate. `DocumentBodyWriter::archiveAbandonedDraftBody`
     reclaims its blob storage — archived (recoverable) then the live blob deleted,
     per locale, via the same `archiveSupersededSnapshot` the superseded path uses,
     in `DB::afterCommit` (so a rolled-back discard never reclaims) and best-effort
     (a storage failure never disturbs the committed discard/save; a safe no-op when
     no archive disk is configured). Safe because a distinct draft body is
     referenced ONLY by `draft_body_descriptor` — never a `Reference` target or the
     published body until publish rebinds it — so once dropped it is orphaned
     nowhere else; the discard's version-guarded append serializes discard-vs-publish.
     The dark `DocumentBodyView` row is left as negligible unreferenced metadata.
     **Still deferred:** a tombstone to drop that row; reclamation for future
     branch-scoped draft bodies (gated by a TODO at `projectBranchDraft`). The
     profile path wiring (a branch draft = a draft body keyed by `scopeId`,
     publish/merge running the same rebound) is a later slice.

### Until the body SERVES from ES

The tree remains the body source of truth; the ES `Document`/`DocumentBody` is a
**metadata + body history mirror** (the body content is now reconciled into it
write-side, but resolve still serves the tree). The studio surfaces a profile
page's history read-only (`writable=false`). Restore/publish/draft on a mirror
whose body the public site does not yet serve would desync it from the tree and
are therefore hidden in that state until the serve switch + lifecycle land.

---

## Consequences

- Profile pages gain per-page metadata history immediately (flag-gated), without
  any regression to the live tree save or the public site.
- `metadataBaseline` gains `scopeId`, `hasServerDraft`, `writable` (optional;
  consumers that don't read them are unaffected — the Next schema strips/ignores
  unknown-to-them fields).
- The create-vs-update decision in the shadow sync reads the projection
  (`DocumentView`); a projection/event-store desync (e.g. a manual projection
  delete) can make the next sync attempt a no-op until a projection rebuild. This
  is acceptable for the best-effort additive mirror and will be revisited when the
  body reconcile lands.
- ADR-0014 #10 is superseded; ADR-0014 #11 is refined (the tree will store page
  references, never embedded catalog data — the catalog constraint stands).
