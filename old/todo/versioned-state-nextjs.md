# Photon — Versioned State: Next.js Studio UI Roadmap

Status: **implementation complete on 2026-06-08; use the Completion Ledger below
as the source of truth for closed scope**.

This document describes how versioned-state capabilities should be surfaced in
the Next.js Photon Studio. It is not a backend v1 implementation checklist and
it is not a v2 plan. The v1 backend/runtime boundary is already finalized: the
normal Profile runtime reads projections, legacy Profile storage is import/audit
tooling only, and ADR-0014 remains the source of truth for the v1 non-ES
perimeter.

## Sources Of Truth

- `.agents/context/AI_INDEX.md` — current bounded-context map and package
  locations.
- `demo/nextjs/src/application/photon/docs/GLOSSARY.md` — current Next.js
  Photon frontend terminology.
- `todo/history/versioned-state.md` — historical versioned-state architecture.
- `todo/history/versioned-state-plan.md` — historical PHP/package v1 plan.
- `/home/user/rx/pkg/php/photon-foundation/photon/docs/adr/0010-profile-dag-migration.md`
  — finalized Profile DAG migration boundary.
- `/home/user/rx/pkg/php/photon-foundation/photon/docs/adr/0014-non-es-perimeter.md`
  — v1 aggregates intentionally outside event sourcing.

If this roadmap conflicts with those sources, use the sources above in that
order and update this file.

## Executive Summary

Photon is website-first: editors should see drafts, history, conflicts,
releases, and recovery directly inside Studio instead of leaving the website for
Filament. The product already has local Studio drafts plus workspace-level
Profile history/branch/merge UI. The 2026-06-08 implementation adds the
package-first document/versioned-state foundation: per-document history,
draft/published/release lenses, conflict and stale-draft contracts, release
preview, editor-facing operations, time-travel helpers, module-owned visual
diff renderers, and HTTP heartbeat presence awareness/cursors.

The important architecture correction is that **Next.js must not become a
generic backend proxy or command gateway**. Next.js remains a thin Studio host
and adapter. Backend writes go through Laravel/package-owned HTTP boundaries
using the app-owned API transport already injected into Photon packages.

## 2026-06-08 Implementation Baseline

Implemented:

- `@init/photon` now exposes runtime versioned-state module contracts,
  capabilities, labels, commands, permissions, diff renderer types, and
  `definePhotonVersionedStateModule()`.
- `PhotonRuntime.versionedState` collects package modules from installable kits.
- `@init/photon-nextjs/versioned-state` exports generic schemas, transport,
  URL lens helpers, hooks, Studio surfaces, a document module, and the generic
  Studio module. It does not import concrete feature packages.
- Photon Laravel package endpoints cover history, preview lenses, restore,
  releases, release contents, stale drafts, editor-visible operations, and the
  typed unsupported generic command boundary.
- Publication Laravel package owns Studio command endpoints for draft, publish,
  discard, revision restore, conflict, and state/revision reads.
- `@init/publication-photon` self-registers publication versioned-state labels,
  actions, capabilities, and publication-specific visual diff behavior.
- `demo/nextjs` and `tests/nextjs` compose only the app-owned transport and
  modules. No generic Next.js command proxy route was added.
- `DocumentBody` CRDT state remains separate from metadata aggregate
  concurrency; presence/cursors are awareness targets over the existing
  Laravel HTTP heartbeat, not WebSocket/SSE free-mouse cursors.
- No additional domain modules were invented. More domains are closed as
  not applicable until a concrete aggregate/domain request exists.

## Completion Ledger

Use this table instead of re-inferring status from the older roadmap text.

| Area | Status | Evidence / Notes |
|---|---|---|
| `@init/photon` runtime contracts | DONE | `PhotonVersionedStateModuleDefinition`, capabilities, labels, permissions, commands, diff types, `definePhotonVersionedStateModule()`, and runtime collection into `PhotonRuntime.versionedState` are implemented in `/home/user/rx/pkg/npm/photon-foundation/photon`. |
| Generic `@init/photon-nextjs/versioned-state` subpath | DONE | Subpath exports schemas, transport, hooks, URL lens helpers, generic surfaces, document module, and Studio module from `/home/user/rx/pkg/npm/photon-foundation/photon-nextjs`. |
| Concrete-domain isolation | DONE | `@init/photon-nextjs/versioned-state` has contract coverage preventing publication/commerce/auth imports; publication-specific labels/actions/diffs live in `@init/publication-photon`. |
| App-owned transport boundary | DONE | Demo/tests compose `createLaravelPhotonVersionedStateTransport(api)`; no generic Next.js command proxy route was added. |
| Photon Laravel HTTP endpoints | DONE | History, preview, restore, release CRUD/content/actions, stale draft, operations, and unsupported generic command boundary are package-owned under `/home/user/rx/pkg/php/photon-foundation/photon`. |
| Publication Laravel HTTP endpoints | DONE | Save draft, publish, discard draft, restore revision, conflict/state/revision endpoints are package-owned under `/home/user/rx/pkg/php/publication-foundation/publication`. |
| Document history / compare / restore UI foundation | DONE | Generic Studio panel, history panel, compare fallback, document bar, and restore command flow are implemented and capability/command gated. |
| Release UI foundation | DONE | Generic Release Bar/Panel and release preview transport path exist and are hidden unless release capability/backend support is present. |
| Time-travel UI foundation | DONE | Read-only time/revision/release lens helpers and Time Travel Bar are implemented; mutating commands are guarded in readonly contexts. |
| Operations panel | DONE | Editor-visible operations endpoint and generic Operations Panel are implemented. |
| Local draft vs server draft terminology | DONE | Types, labels, glossary, and UI distinguish browser-local IndexedDB draft from backend server draft. |
| Workspace history separation | DONE | Workspace Profile history remains workspace-level; document history is only attached when a document aggregate/baseline exists. |
| Contract tests | DONE | `tests/nextjs/contracts/versioned-state-nextjs.contract.test.ts` covers no Next proxy, generic subpath, no feature imports, public-runtime separation, app composition, URL lenses, history/action pure helpers, module-specific diff renderer wiring, diff/conflict fallback, and transport mapping. |
| PHP tests | DONE | Photon and Publication package Pest tests cover the new Studio endpoints; full Laravel app test suite passed after wiring. |
| Live proof | DONE | Docker stack was verified on ports `3100` and `8100`; API proof covered history, readonly revision/release preview, restore append, conflict mapping, stale draft, and operations. |
| Generated npm dist / consumer sync | DONE | Changed npm packages were built and generated dist was committed; demo/tests consumers were reinstalled/synced and built. |
| Dedicated hook-level TS tests for history pagination and readonly UI mutation guards | DONE | `@init/photon-nextjs/versioned-state` exposes pure history pagination/action guard helpers used by the hook/UI, with contract coverage in `tests/nextjs/contracts/versioned-state-nextjs.contract.test.ts` and no jsdom/testing-library dependency. |
| Rich module-specific visual diffs | DONE | `PhotonCompareView` and `PhotonConflictDialog` use `module.diff` when registered; document and publication modules provide human-readable diff renderers, while `createPhotonStructuredDiff()` remains the fallback for modules without a renderer. |
| CRDT presence/cursors | DONE | `PhotonStudioPresenceParticipant` carries typed `target/cursor` awareness while preserving `editingTarget`; `useStudioCollaboration` merges HTTP heartbeat participants from Laravel `PresenceTracker`; canvas block targets render remote participant chips and field/page/site targets stay in presence strip labels. |
| More domain modules beyond document/publication | CLOSED / not applicable | Extension points are ready, but additional domain modules are intentionally not implemented until a concrete aggregate/domain is requested. |

## Current Baseline

| Capability | Current status | Evidence |
|---|---|---|
| Local Studio draft in IndexedDB | Implemented | `@init/photon/src/studio/photon-studio/use-studio-persistence.ts` |
| Manual save / saving / saved UI | Implemented | `@init/photon/src/studio/editor-dock/editor-save-button.tsx` |
| Revert local draft | Implemented | `EditorResetDialog`, `photon:local-draft-reverted` toast |
| Workspace Profile history | Implemented at workspace level | `@init/photon-nextjs/src/components/workspace-panel/workspace-profile-sections.tsx` |
| Workspace branch/merge UI | Implemented at workspace level | `@init/photon-nextjs/src/components/workspace-panel/workspace-merge-section.tsx` |
| `definePhotonVersionedStateModule()` | Implemented as runtime module SDK | `@init/photon/src/sdk/versioned-state.ts` |
| Per-document history panel | Implemented generically | `@init/photon-nextjs/src/versioned-state/studio-panel.tsx` |
| Draft vs published document lens | Implemented as generic URL lens helpers/surfaces | `@init/photon-nextjs/src/versioned-state/url-state.ts` |
| Stale draft banner | Implemented generically and capability-gated | `@init/photon-nextjs/src/versioned-state/surfaces.tsx` |
| Concurrent edit conflict UI | Implemented as generic conflict dialog/mapping | `@init/photon-nextjs/src/versioned-state/diff.ts`, `surfaces.tsx` |
| Release management UI in Studio | Implemented as generic release bar/panel, capability-gated | `@init/photon-nextjs/src/versioned-state/surfaces.tsx` |
| Release preview lens | Implemented as read-only lens helper and transport preview path | `@init/photon-nextjs/src/versioned-state/url-state.ts`, `transport.ts` |
| Time-travel UI | Implemented as read-only lens helper/bar | `@init/photon-nextjs/src/versioned-state/surfaces.tsx` |
| Operations viewer in Studio | Implemented for editor-visible operations | `@init/photon-nextjs/src/versioned-state/surfaces.tsx` |
| CRDT presence/cursors | Implemented as HTTP heartbeat awareness | `@init/photon/src/studio/photon-studio/use-studio-collaboration.ts`, canvas presence overlay, and Laravel `PresenceTracker`; no metadata aggregate-version concurrency is added to `DocumentBody` |

Current local drafts are not server drafts. They are browser-local recovery
state. The current `contentRevision`/save state inside Studio is client
coordination, not a persisted aggregate version. Current workspace history is
whole-profile history, not per-document history.

## Hard Boundaries

### Runtime Ownership

- `@init/photon` owns core Studio primitives, installable kit metadata,
  `definePhotonVersionedState()`, and package-agnostic type contracts.
- `@init/photon-nextjs` owns Next.js adapter UI surfaces, host-page wiring,
  workspace panel integration, URL synchronization, and transport adapters.
- Feature packages own their domain versioned-state modules: event labels,
  domain commands, permissions, field diff renderers, release affordances, and
  domain-specific history presentation.
- Laravel/PHP packages own command handling, authorization, read models,
  read-your-writes guarantees, event history, release state, and replay.
- `demo/nextjs` and `tests/nextjs` remain thin shells that compose packages and
  app-owned transport. They must not own framework versioned-state logic.

### HTTP And Transport Boundary

Do not add a generic Next.js command-bus route as a proxy. That would
reintroduce the proxy ownership that current contracts intentionally removed.

Correct direction:

```ts
export type PhotonVersionedStateTransport = {
  executeCommand(input: PhotonCommandRequest): Promise<PhotonCommandResult>;
  history(input: PhotonHistoryRequest): Promise<PhotonHistoryPage>;
  restore(input: PhotonRestoreRequest): Promise<PhotonCommandResult>;
  releases(input: PhotonReleaseQuery): Promise<PhotonReleaseSummary[]>;
};

export const photonApp = createPhotonApp({
  services: {
    http: appApi,
    versionedState: createLaravelPhotonVersionedStateTransport(appApi),
  },
  modules: [
    createCoreVersionedStateStudioModule(),
    createPublicationVersionedStateModule(),
  ],
});
```

The transport may call Laravel endpoints, server actions, or route handlers when
the host app explicitly owns that policy. The public contract is the injected
transport interface, not a hardcoded URL inside `@init/photon-nextjs`.

### Extension Boundary

Core Studio should not infer domain meaning from command names, event class
names, route ids, roles, or badges. A feature module must register what it owns:

```ts
export const publicationVersionedStateModule = definePhotonVersionedStateModule({
  aggregateType: "publication",
  labels: {
    PublicationCreated: { label: "Created", icon: "plus" },
    PublicationPublished: { label: "Published", icon: "star", highlight: true },
  },
  commands: {
    saveDraft: savePublicationDraftCommand,
    publish: publishPublicationCommand,
    restore: restorePublicationCommand,
  },
  permissions: ({ actor }) => ({
    canPublish: actor.can("publications.publish"),
    canViewHistory: true,
  }),
  diff: publicationDiffRenderer,
});
```

The exact factory names are roadmap-level names. Implementation may choose
different names, but the dependency direction must remain the same.

## Product Concepts

### Workspace History

Workspace history is the current Profile-level DAG history. It answers: “what
did the whole site/workspace look like at this revision?” This is already
available through the workspace panel and is primarily an admin/recovery tool.

Workspace history remains useful after document-level history is added, but it
must not be presented as the main content-editor history.

### Document History

Document history is per aggregate/document history. It answers: “what happened
to this article/page/product and how do I preview or restore a previous
version?” This is the main missing editor-facing layer.

Document history entries are read from backend history/read models. Imported
legacy Profile events may appear as synthetic migration history where relevant,
but normal Profile runtime must not read legacy tables.

### Studio Lenses

Studio needs explicit read lenses:

| Lens | Meaning |
|---|---|
| `current` | published/current state visible to visitors |
| `draft` | server-backed document draft where supported |
| `local-draft` | browser-local unsaved Studio recovery state |
| `release` | state inside a selected release |
| `revision` | read-only preview of a selected revision/event |
| `time` | read-only preview as of a timestamp |

Do not overload the existing local IndexedDB draft and call it server draft.
They are different states with different durability and conflict semantics.

## Target Studio UI

### Document Bar

The Document Bar is a package-provided Studio surface near the editor dock or
above the canvas. It must be generic and module-driven.

Minimum content:

```text
[Back] [Document title] [Lens: current/draft/release/revision] [History] [Save]
```

Optional module-provided actions:

- Save draft.
- Publish now.
- Add to release.
- Schedule publish.
- Discard server draft.
- Restore from revision.

The bar must clearly distinguish local unsaved changes from persisted server
draft state.

### History Panel

The History Panel is a generic surface populated by registered versioned-state
modules.

It must support:

- timeline entries with module-provided labels/icons;
- filtering by published/draft/release/all where supported;
- previewing a revision as a read-only Studio lens;
- restoring a revision by appending a new restore event/command;
- pagination;
- synthetic migration-history badges for imported events.

It should not expose backend words such as aggregate, projection, append order,
or schema version in editor-facing copy.

### Compare View

Compare view is a generic shell with module-provided diff renderers. It should
support:

- revision vs current;
- draft base vs current;
- mine/base/theirs for conflicts;
- release candidate vs current.

If a module has no custom diff renderer, fall back to structured JSON/path diff
inside an admin-only advanced section.

### Conflict UI

The Studio conflict UI handles optimistic-concurrency failures from backend
commands. It is different from workspace branch merge conflicts.

Required behavior:

- show a toast when save fails due to a concurrent write;
- open a review modal with base/mine/theirs where backend can provide it;
- allow module-provided conflict resolution strategies;
- keep local draft data until the user resolves or discards it;
- refresh expected version after successful resolve/rebase.

### Stale Draft Banner

A stale server draft means the published/current state changed after the draft
base. This can happen after release publish or another editor action.

Required actions:

- view what changed;
- rebase automatically when backend says paths are non-overlapping;
- open conflict UI when backend reports overlapping changes;
- discard server draft if permissions allow.

### Release Studio UI

Release UI is a post-v1 Studio feature for aggregates that support releases.
It must respect ADR-0014: carts/orders, operational stock stores, reference
data, and the profile-workspace direct `PhotonDocument` path are not forced into
ES release semantics in v1.

Required surfaces:

- Release Bar: active release context and preview/publish actions.
- Release Panel: documents in release, diff, remove, schedule/publish.
- Add-to-release flow from Document Bar.
- Release preview lens for rendering candidate state.

### Time Travel

Time travel is read-only. It should use backend time-travel/history support and
must never mutate editor state.

URL state should be shareable, but the concrete query keys belong to
`@init/photon-nextjs` host helpers, not feature modules.

### Operations Viewer

Studio operations are for editor-visible work only: bulk publish, restore,
release publish, import completion, or reversible content operations.

Admin-only operations remain in Filament/ops tooling:

- global compliance audit;
- GDPR erasure;
- causation/correlation explorer;
- blue-green rebuild triggers;
- PhpStan/lint enforcement.

### CRDT Presence

`DocumentBody` is a no-concurrency-control aggregate for CRDT body content.
Studio presence/cursors are implemented as editor awareness over the existing
Laravel HTTP heartbeat. The payload carries typed `target` and `cursor` data
alongside legacy `editingTarget`; the backend returns current room participants
from `PresenceTracker`, and the frontend merges them with the local
BroadcastChannel fast path. Metadata conflicts still use optimistic
concurrency. Body and metadata remain separate concepts in UI and transport.

## SDK / Package Shape

### Current SDK

The SDK now exposes actual Studio module contracts:

```ts
type PhotonVersionedStateModuleDefinition = {
  aggregateType: string;
  capabilities: PhotonVersionedStateCapabilities;
  labels: PhotonVersionedStateLabelRegistry;
  commands: PhotonVersionedStateCommandRegistry;
  diff?: PhotonVersionedStateDiffRenderer;
  permissions?: PhotonVersionedStatePermissionResolver;
};
```

Modules register through installable kits and are collected into
`PhotonRuntime.versionedState`. Avoid separate registries in unrelated places.

### `@init/photon-nextjs` Export

`@init/photon-nextjs/versioned-state` exports generic adapters/surfaces and
accepts injected transport/module data. It must not import feature packages
directly and must not hardcode Laravel URLs.

Candidate exports:

```ts
export {
  createPhotonVersionedStateStudioModule,
  createLaravelPhotonVersionedStateTransport,
  usePhotonDocumentHistory,
  usePhotonDocumentVersionedState,
  PhotonDocumentBar,
  PhotonHistoryPanel,
  PhotonConflictDialog,
  PhotonStaleDraftBanner,
  PhotonReleaseBar,
  PhotonReleasePanel,
  PhotonTimeTravelBar,
};
```

Names are placeholders. The acceptance criterion is the boundary, not the exact
identifier names.

## Implementation Roadmap

### Phase 0 — Contract And Boundary Cleanup

Status: implemented.

- Add source contracts that fail if demo/Next app introduces generic backend
  command proxy routes.
- Add package export contracts for the versioned-state subpath when
  implementation starts.
- Add docs/glossary terms for document history, workspace history, Studio lens,
  local draft, server draft, and versioned-state module.
- Keep current workspace history tests green.

Result: follow-up work has a safe architecture boundary.

### Phase A — Transport And Read-Only History Foundation

Status: implemented.

- Define `PhotonVersionedStateTransport`.
- Implement Laravel-backed transport adapter using app-owned API client.
- Add `usePhotonDocumentHistory`.
- Add a read-only `PhotonHistoryPanel`.
- Support module-provided event labels.
- Add pagination and loading/error states.

Result: an editor can open per-document history and preview entries without
mutating anything.

### Phase B — Document Bar And Lenses

Status: implemented.

- Add Document Bar surface.
- Normalize URL helpers for document lens state.
- Make revision/time lenses read-only.
- Keep local IndexedDB draft indicator separate from server draft indicator.

Result: users can tell what they are viewing and whether editing is allowed.

### Phase C — Restore And Server Draft Baseline

Status: implemented for generic restore and publication-owned server draft commands.

- Add module command descriptors for save draft and restore.
- Execute commands through injected transport.
- Add restore confirmation modal.
- Preserve local draft as safety net before restore.
- Refresh history/read model after command using read-your-writes metadata from
  the backend where available.

Result: document-level revision restore works without rewriting history.

### Phase D — Publish, Conflict, And Stale Draft

Status: implemented at generic UI/transport boundary with publication-owned command endpoints.

- Add publish and discard draft actions.
- Map backend concurrency/stale errors into typed UI states.
- Add conflict dialog with module-provided diff/resolution support.
- Add stale draft banner and rebase flow.
- Add toast integration through existing interaction/toast surfaces.

Result: editors can safely save/publish while others are changing the same
document.

### Phase E — Release Studio UI

Status: implemented generically and capability-gated.

- Add release context transport methods.
- Add Release Bar and Release Panel.
- Add add-to-release flow.
- Add release preview lens.
- Add publish/schedule actions where backend capability is enabled.

Result: editors can prepare and preview atomic sets of content changes in
Studio.

### Phase F — Time Travel And Operations Viewer

Status: implemented for read-only lens helpers and editor-visible operations panel.

- Add timestamp lens.
- Add event navigation controls.
- Add editor-visible operations toast/panel.
- Keep global audit, GDPR, causation, rebuilds, and CI enforcement out of
  Next.js Studio.

Result: editors get recovery visibility; ops-only workflows stay in the proper
admin/ops tools.

### Phase G — CRDT Presence

Status: done in the 2026-06-08 completion pass.

Goal: make collaborative body editing visible.

- Use the existing Laravel HTTP heartbeat, not WebSocket/SSE.
- Store and return typed `target/cursor` awareness in `PresenceTracker` while
  keeping legacy `editingTarget` compatibility.
- Render remote participant chips for selected remote block targets; field,
  page, and site targets stay in the presence strip/inspector label model.
- Keep metadata concurrency separate from body CRDT state.

Result: co-editing becomes understandable without weakening metadata conflict
rules.

## Acceptance Contracts

Add or update contracts as implementation starts:

- `@init/photon-nextjs` must not export a hardcoded backend command proxy.
- `demo/nextjs` and `tests/nextjs` must not own versioned-state framework
  logic; they compose modules and transport only.
- `@init/photon-nextjs/versioned-state` must not import concrete feature
  packages.
- Feature modules must self-register labels, actions, permissions, and diff
  renderers.
- Public runtime bundles must not import admin Studio versioned-state surfaces.
- Read-only revision/time/release preview lenses must block editor mutations.
- Local IndexedDB draft state must remain separate from server draft state.
- Conflict UI must preserve local draft data until explicit resolve/discard.
- Release UI must respect ADR-0014 and only appear for aggregates with release
  capability.
- DocumentBody presence must not introduce aggregate-version concurrency for
  body events.

## Documentation Updates Required When Implementing

- Update `demo/nextjs/src/application/photon/docs/GLOSSARY.md` with the new
  Studio terms.
- Update `.agents/context/AI_INDEX.md` when package exports or ownership
  changes.
- Add package README coverage for `@init/photon-nextjs/versioned-state` when the
  export exists.
- Keep this roadmap current after each phase; do not let the “current baseline”
  table drift.

## Explicit Non-Goals

- Do not implement multi-tenancy here.
- Do not move ADR-0014 non-ES aggregates into event sourcing to satisfy Studio
  UI.
- Do not add a generic Next.js command proxy route.
- Do not make `@init/photon-nextjs` know concrete publication/commerce/auth
  event labels.
- Do not replace Filament/ops tooling for global audit, GDPR erase,
  causation/correlation explorer, rebuild operations, or CI enforcement.

## Deprecated Ideas From The Older Draft

The previous draft had useful UX sketches, but these parts are no longer
acceptable without changes:

- A hardcoded generic Next.js commands endpoint as the main command path.
- `commandAction()` implemented as a fetch wrapper to a Next-owned route.
- A single `@init/photon-nextjs/versioned-state` import that owns both generic
  UI and domain semantics.
- Treating browser-local IndexedDB drafts as equivalent to server drafts.
- Treating workspace Profile history as a substitute for per-document history.

The retained direction is the user-facing goal: expose history, drafts,
conflicts, releases, time travel, operations, and presence in Studio with clear
language and clear modes.

## Live Proof Checklist For Future Implementation

Each implementation phase must produce live proof appropriate to the change:

- package contract tests in `tests/nextjs`;
- `pnpm test:contracts` for Next.js source/package boundaries;
- Laravel tests for any new backend history/command/release endpoint;
- a running demo stack proof showing the Studio surface and HTTP behavior;
- no source-contract regressions that reintroduce Next-owned backend proxy
  policy.
