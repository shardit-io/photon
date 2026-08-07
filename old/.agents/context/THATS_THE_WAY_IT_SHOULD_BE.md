# Intentional decisions

Decisions recorded here are deliberate, not oversights. Agents must not silently
"fix" anything in this list — if a decision needs to change, raise it with the
user first.

## ADR archive consolidation (2026-05-18)
There is **one** ADR archive at
`pkg/php/photon-foundation/photon/docs/adr/`. The previously-duplicated
`docs/adr/` archive at the repo root has been folded into the package archive
(ADR-0013-non-es-perimeter → 0014-non-es-perimeter). Do not recreate a separate
repo-level ADR archive.

## Non-ES perimeter
Several aggregates intentionally stay outside event sourcing in v1 (Cart/Order,
StockLevel, PublicationTag, CatalogOption, PhotonDocument profile-workspace
path, etc.). See ADR-0014 for the full list and reasoning. Do not promote any
of these to ES without product approval.

## Profile-workspace pages → event-sourcing reconcile (A1, approved 2026-06-12)
The "PhotonDocument profile-workspace path" non-ES item above is being
**deliberately reconciled onto event sourcing** under initiative A1 (per-page
draft/publish/history in the profile builder). The user approved this in plan
mode ("Reconcile profile→ES", which supersedes ADR-0014 #10); ADR-0017 will
record it formally. This is NOT an oversight — do not "restore" the non-ES path.

Rollout is sliced and flag-gated behind `config('photon.es_profile_pages')`
(default **false** → zero behaviour change until a profile opts in):
- **P3b (done, additive shadow):** a profile-workspace page save still writes
  the tree + body exactly as before; in ADDITION it mirrors the page METADATA
  onto a derived-identity ES `Document` (`Init\Photon\Pages\Support\ProfileShadowDocument`
  — `documentId` = UUIDv5(profileId,pageKey); shadow `page_key` and `route`
  column are namespaced `profile:{profileId}:{pageKey}` to avoid the unique-column
  collision while the real route stays in `document_payload`). This makes
  `metadataBaseline.documentId` resolvable so the per-page History panel /
  Document Bar light up. The shadow sync is best-effort (wrapped, reported,
  swallowed) and must never break the live tree save.
- **Later slices:** saves become branch-scoped drafts (publish gate), the tree
  stores page REFERENCES instead of embedded bodies (refines ADR-0014 #11), and
  the draft body moves into ES (un-gating the P2 422). Until then the tree
  remains the body source of truth — the ES Document is a metadata/history mirror.

## Profile workspace tree must not embed catalog
`ProfileProjector.applyWorkspaceCommitted` writes a whole-tree JSON snapshot
into `ProfileView.latest_tree`. Marketplaces with 1000+ SKUs must keep products
in a separate aggregate and reference them by id — never embed catalog data in
profile snapshots. (ADR-0014 #11.)

## Profile dual-namespace `src/Profile/` + `src/Profiles/` (2026-05-18)
This is **transitional**, not the target state. `Profile/` is the new ES path;
`Profiles/` is the legacy DAG. The two cross-import.

User explicitly **declined** the `src/Profiles/` → `src/Profile/Legacy/` rename
(C-2) on 2026-05-18 during loop iteration. The mechanical rename + reader
migration of `WebsiteProfileManager` from `photon_profile_branches` /
`WebsiteProfileBranch::query()` to `ProfileView` / `ProfileRevisionView`
remains valid technical debt, but is **out of scope until reopened by the
user**. Do not re-ask.

The Profile DAG → events migration itself (B-3, formerly "ProfileLegacyImported
family") is **complete** as of 2026-05-18:
- All 3 import events (`ProfileSnapshotImported`, `ProfileBranchImported`,
  `ProfileAuditImported`) exist.
- All 3 hidden legacy-import stage commands
  (`profile:import-legacy:{revisions,branches,audits}`) plus the umbrella
  `profile:import-legacy --audit-and-swap` artisan command exist.
- `ProfileProjector` has matching `applyProfileBranchImported` and
  `applyProfileAuditImported` handlers.
- `ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET` implements the
  feature-flag semantics the audit called `usesEventSourcedReads()`.

As of 2026-05-27, post-cutover legacy imports are intentionally blocked. Once
the profile live target is `event_sourced`, both the public import command and
its hidden stage commands fail before reading legacy source tables.

What's still wired only as plumbing: `currentLiveTarget()` is consulted by
admin tooling, not by domain readers like `WebsiteProfileManager`. Switching
real readers = the work blocked above.

## DocumentBody aggregate split deferred to v2 (2026-05-18)
ADR-0015 records this. v1 ships with the single `Document` aggregate. v2 must
land the split before any high-frequency `DocumentBodyApplied` emitter (Yjs
keystroke updates) is wired up.

## H-2 Profile branches → Releases (2026-05-18)
User deferred. Profile structural-draft UX needs product input before this can
move. Do not implement speculatively.

## Rejected child-profile branch manager experiment (2026-06-03)
The temporary `App\Domain\Profiles\WebsiteProfileManager` child-profile branch
flow was rejected during round-2 review and is not part of the live contract.
`rg -n -F 'App\\Domain\\Profiles\\WebsiteProfileManager' demo/laravel demo/pkg/php/photon-foundation/photon .agents`
now resolves only docs and the Laravel regression test path; runtime wiring
continues to use `Init\Photon\Profiles\Services\WebsiteProfileManager` through
`Init\Photon\Providers\ProfileServiceProvider` and
`Init\Photon\Profiles\Http\Controllers\CreateWebsiteProfileBranchController`.
Do not reintroduce a second app-local branch orchestration surface or
child-profile lineage writes without an approved end-to-end contract update for
controllers, read models, authorization, and usecases.

## ReplaySafetyInspector is a service-collector, not a phpstan Rule (2026-05-18)
`Init\Photon\PhpStan\Rules\ReplaySafetyInspector` does **not** implement
`PHPStan\Rules\Rule`. It is an AST-inspection helper exposing methods like
`hasSagaReplayGuard(ClassMethod): bool`, registered as a phpstan service so
the real rules (`NoExternalCallWithoutReplayCheck`, `NoDirectWritesAnywhere`,
`WorkflowEntrypointContextRule`, etc.) can inject it. It must NOT have the
`tags: phpstan.rules.rule` registration — adding that tag makes phpstan try
to load it as a rule and crash with "Service of type … does not implement
interface PHPStan\Rules\Rule." The fix.md B-4 closure originally claimed
the missing tag was a bug — that was a misread of the audit. Leave it
untagged.

## Commerce sagas live in commerce-foundation, not photon-foundation (2026-05-18)
`OrderSagaPayload`, `EmailSaga`, `PaymentSaga`, `WebhookSaga`, `PaymentGateway`,
`SimulatedPaymentGateway`, `LaravelOrder*` senders, and their saga
events/activities live under
`pkg/php/commerce-foundation/commerce-order/src/Sagas/` with namespace
`Init\Commerce\Order\Sagas\`. Photon core (`pkg/php/photon-foundation/photon/src/VersionedState/Sagas/`)
keeps only the saga framework primitives (`Saga`, `SagaRegistry`, `SagaStart`,
`SagaStartView`, `SagaLifecycleStore`, `PersistedEventSagaStarter`, plus saga
inspection helpers). Config keys for sagas live under `commerce.sagas.*`, not
`photon.sagas.*`.

## Photon admin first paint is server-authoritative for interface state (2026-06-09)
The admin shell must not render one interface locale on SSR and then flip to a
different locale during hydration based on client-only storage. Route/server
state is authoritative for the first paint; client-side persistence may enrich
later navigations only after the server can render the same state up front. Do
not reintroduce mount-time `localStorage` reads that mutate visible admin
content after hydration.

The same rule applies to builder document state. Browser-local drafts may be
offered for explicit restore/discard after hydration, but they must not
auto-apply over the Laravel-rendered document on first paint.

## Restore is domain-owned; profile rollback is branch/merge (GAPS A3, decided 2026-06-13)
The generic `POST /versioned-state/restore` (`Http/Controllers/VersionedState/RestoreVersionedStateController.php`)
restores **`Document::TYPE` only** and 422s every other aggregate
(`versioned_state_restore_unsupported`, controller:37-45). **This 422 is BY DESIGN, not a gap.**
Restore semantics are aggregate-specific and each domain owns its own:
- **Document** — generic endpoint; restore = a forward `UpdateDocumentMetadata`
  (`DocumentMetadataUpdated`) that overwrites current metadata at version+1 (no conflict path).
- **Publication** — its own `RestorePublication` / `PublicationStateRestored`.
- **Settings** — its own `RestoreSettingsRevision`.
- **Profile workspace** — **branch/merge is the canonical rollback** (the DAG model,
  ADR-0010): `CreateBranch(fromRevisionId)` + `MergeBranches(strategy, manualResolutions)`
  → `ProfileBranchesMerged` (whole-tree, conflict-aware via client manual resolutions,
  fully auditable: actor/message/changeSummary/parents). Profiles roll the whole tree, not a page.

**Decision (option a over option b):** do NOT extend the generic restore controller into a
single uniform "restore any aggregate" endpoint. That would force a core controller to know
every aggregate's restore semantics + conflict model (Document overwrite ≠ profile tree-merge ≠
publication revision-restore) — the exact "core knows concrete extensions" inversion the IoC
rules forbid. Keep restore an extension each bounded context owns; the generic endpoint stays a
thin Document adapter. **A2 dashboard restore buttons must route per-aggregate-type** to its own
restore, never a god-restore.

**Profile PAGES (now dual-tracked shadow Documents, ADR-0017):** per-page restore via the
Document endpoint stays HIDDEN (`writable=false`) until the ES serve switch makes the shadow the
body authority — restoring shadow metadata while the tree still serves the body would desync them
(ADR-0017 "Until the body SERVES from ES"). So today the only profile rollback is branch/merge;
per-page Document restore unlocks (still Document-scoped) only after the serve switch.

**Minor follow-up (not architecture):** the Document restore path emits `DocumentMetadataUpdated`,
so a restore is indistinguishable from a normal edit in the event log. `DocumentStateRestored` is
already defined + applied by the aggregate/projector but unused by the restore path — emit it from
the controller for audit clarity. Low priority.

User may override this course.
