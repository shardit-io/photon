<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Http\Support\PhotonPageReadYourWritesTargetResolver;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotUnavailable;
use Init\Photon\Pages\Crdt\PresenceTracker;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Support\ProfileShadowDocument;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\Registry\PhotonIntegrationRegistry;
use Init\Photon\VersionedState\Async\ReadModelBarrierUnsatisfiedException;
use Init\Photon\VersionedState\Async\ReadYourWritesGuard;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;
use Init\Photon\Workspace\Support\InteractsWithPhotonWorkspace;

class ResolvePhotonPageController extends Controller
{
    use InteractsWithPhotonWorkspace;

    public function __invoke(
        Request $request,
        PhotonPageManager $pageManager,
        PhotonIntegrationRegistry $integrationRegistry,
        PhotonWorkspaceVersioningBridge $versioningBridge,
        PhotonAuthorizer $authorizer,
        PresenceTracker $presenceTracker,
        ReadYourWritesGuard $readYourWrites,
        PhotonPageReadYourWritesTargetResolver $readYourWritesTargetResolver,
    ): JsonResponse {
        $validated = $request->validate([
            'path' => ['required', 'string'],
            'lastRecordedEventId' => ['nullable', 'string', 'uuid'],
            // A2 whole-site preview lens — an authorized admin may view a draft/
            // scheduled release's STAGED content via ?photonRelease=<id>. Hard-gated
            // on canManage (see maybeApplyReleaseLens); ignored for everyone else.
            'releaseId' => ['nullable', 'string', 'uuid'],
        ]);

        $workspace = $this->resolvePublicWorkspace($request);
        $requestedLastRecordedEventId = $this->normalizeLastRecordedEventId($validated['lastRecordedEventId'] ?? null);
        $readYourWritesTarget = $this->resolveReadYourWritesTarget(
            $workspace,
            $versioningBridge,
            $readYourWritesTargetResolver,
            $requestedLastRecordedEventId,
            (string) $validated['path'],
        );
        $honoredLastRecordedEventId = $readYourWritesTarget === null
            ? null
            : $requestedLastRecordedEventId;

        try {
            $resolved = $this->resolveWithReadYourWrites(
                $readYourWrites,
                $readYourWritesTarget,
                $honoredLastRecordedEventId,
                fn (): ?array => $pageManager->resolveByPath($validated['path'], $workspace),
            );
        } catch (ReadModelBarrierUnsatisfiedException) {
            return response()->json([
                'code' => 'read_your_writes_unsatisfied',
                'message' => 'The requested page state is not yet available for the supplied causal token.',
                'lastRecordedEventId' => $honoredLastRecordedEventId,
            ], 409);
        } catch (DocumentBodySnapshotUnavailable) {
            return response()->json([
                'code' => 'document_body_snapshot_unavailable',
                'message' => 'The requested document body snapshot is temporarily unavailable.',
            ], 503);
        }
        $workspaceState = $versioningBridge->describe($workspace);

        abort_if($resolved === null, 404, 'Photon page not found.');

        $resolved = $this->maybeApplyReleaseLens(
            $request,
            $workspace,
            $resolved,
            isset($validated['releaseId']) ? (string) $validated['releaseId'] : null,
            $authorizer,
        );

        [$metadataBaseline, $collaboration] = $this->eventSourcedCollaborationPayload(
            $request,
            $workspace,
            (string) ($resolved['page']['key'] ?? ''),
            $resolved['workspace'] ?? $workspaceState['workspace'],
            $authorizer,
            $presenceTracker,
            $honoredLastRecordedEventId,
        );

        return response()->json([
            'workspace' => $resolved['workspace'] ?? $workspaceState['workspace'],
            'capabilities' => $resolved['capabilities'] ?? $workspaceState['capabilities'],
            'page' => $resolved['page'],
            'document' => $resolved['document']->toArray(),
            'resources' => $resolved['resources'],
            'pageSettings' => $resolved['pageSettings'],
            'runtimeData' => $resolved['runtimeData'],
            'site' => $resolved['site'],
            'metadataBaseline' => $metadataBaseline,
            'collaboration' => $collaboration,
            'pages' => $pageManager->catalog($workspace),
            'integrations' => $integrationRegistry->toArray(),
            'lastRecordedEventId' => $honoredLastRecordedEventId,
        ]);
    }

    /**
     * @param  Closure(): (array<string, mixed>|null)  $read
     * @return array<string, mixed>|null
     */
    private function resolveWithReadYourWrites(
        ReadYourWritesGuard $readYourWrites,
        ?array $readYourWritesTarget,
        ?string $lastRecordedEventId,
        Closure $read,
    ): ?array {
        $token = $this->normalizeLastRecordedEventId($lastRecordedEventId);

        if ($token === null || $readYourWritesTarget === null) {
            return $read();
        }

        return $readYourWrites->read(
            $readYourWritesTarget['surface'],
            ['id' => $readYourWritesTarget['id']],
            $token,
            $read,
        );
    }

    /**
     * @return array{id:string, surface:string}|null
     */
    private function resolveReadYourWritesTarget(
        PhotonWorkspace $workspace,
        PhotonWorkspaceVersioningBridge $versioningBridge,
        PhotonPageReadYourWritesTargetResolver $readYourWritesTargetResolver,
        ?string $lastRecordedEventId,
        string $path,
    ): ?array {
        $token = $this->normalizeLastRecordedEventId($lastRecordedEventId);

        if ($token === null || $versioningBridge->usesProfileVersioning($workspace) || ! $workspace->isDefault()) {
            return null;
        }

        return $readYourWritesTargetResolver->resolve($token, $path);
    }

    /**
     * A2 whole-site `?photonRelease=` preview lens.
     *
     * When `?photonRelease=<id>` is present AND the viewer can manage the page,
     * overlay the page's STAGED release metadata onto the resolved document. The
     * live body blocks are KEPT — page bodies are not release-staged yet, so the
     * lens previews the release's staged page metadata (name/route/...) over the
     * live content; when body release-staging lands, serve the release-scoped body
     * here. LEAKAGE GUARD: an unauthorized viewer NEVER receives release content —
     * `releaseId` is ignored and the live document is served. Pages not staged in
     * the release fall back to live (no `release_payload` for this release).
     *
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private function maybeApplyReleaseLens(
        Request $request,
        PhotonWorkspace $workspace,
        array $resolved,
        ?string $releaseId,
        PhotonAuthorizer $authorizer,
    ): array {
        $pageKey = (string) ($resolved['page']['key'] ?? '');

        if ($releaseId === null || $pageKey === '' || ! $authorizer->canManage($request, $pageKey)) {
            return $resolved;
        }

        $lookupKey = $pageKey;

        if ($workspace->profileId !== null && (bool) config('photon.es_profile_pages', false)) {
            $lookupKey = ProfileShadowDocument::pageKey($workspace->profileId, $pageKey);
        }

        $view = DocumentView::query()->where('page_key', $lookupKey)->first();

        if ($view === null) {
            return $resolved;
        }

        $releasePayload = is_array($view->release_payload) ? $view->release_payload : null;

        if (($releasePayload['release_id'] ?? null) !== $releaseId) {
            return $resolved;
        }

        $staged = is_array($releasePayload['payload'] ?? null) ? $releasePayload['payload'] : null;

        if ($staged === null || ! ($resolved['document'] instanceof PhotonDocumentData)) {
            return $resolved;
        }

        $live = $resolved['document']->toArray();

        $resolved['document'] = PhotonDocumentData::createFromPayload([
            ...$live,
            ...$staged,
            'blocks' => $live['blocks'] ?? [],
        ]);

        return $resolved;
    }

    /**
     * @param  array<string, mixed>|null  $workspaceState
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private function eventSourcedCollaborationPayload(
        Request $request,
        PhotonWorkspace $workspace,
        string $pageKey,
        ?array $workspaceState,
        PhotonAuthorizer $authorizer,
        PresenceTracker $presenceTracker,
        ?string $lastRecordedEventId,
    ): array {
        if (
            $pageKey === ''
            || ! $authorizer->canManage($request, $pageKey)
        ) {
            return [null, null];
        }

        // Profile-workspace pages reconcile onto an event-sourced shadow Document
        // keyed by a profile-namespaced page key (the public key collides across
        // profiles + the default workspace). The default workspace looks up the
        // real key unchanged. Authorization + presence stay on the real page key.
        $lookupKey = $pageKey;
        $scopeId = null;

        if ($workspace->profileId !== null && (bool) config('photon.es_profile_pages', false)) {
            $lookupKey = ProfileShadowDocument::pageKey($workspace->profileId, $pageKey);
            $scopeId = DocumentBranchDraftStore::scopeId($workspace->profileId, $workspace->branch);
        }

        $view = DocumentView::query()
            ->where('page_key', $lookupKey)
            ->first();

        if ($view === null) {
            return [null, null];
        }

        $bodyAggregateId = is_string($view->getAttribute('body_aggregate_id'))
            ? (string) $view->getAttribute('body_aggregate_id')
            : null;
        $documentId = is_scalar($view->getKey()) ? (string) $view->getKey() : null;

        if ($bodyAggregateId === null || trim($bodyAggregateId) === '' || $documentId === null) {
            return [null, null];
        }

        // hasDraft (draft_payload present), NOT exists (row present): a scoped
        // publish promotes the draft to the branch's published surface and leaves
        // the row in place (A1/P4-profile Slice 2), so a published-only branch must
        // report no server draft — the Document Bar offers Discard/Publish only
        // when there is a working draft to act on.
        $hasServerDraft = $scopeId !== null
            && app(DocumentBranchDraftStore::class)->hasDraft($documentId, $scopeId);

        $locale = trim(strtolower((string) app()->getLocale()));
        $normalizedLocale = $locale === '' ? 'en' : $locale;

        return [
            [
                'documentId' => $documentId,
                'expectedAggregateVersion' => (int) ($view->aggregate_version ?? 0),
                'expectedHeadRevisionId' => is_string($workspaceState['headRevisionId'] ?? null)
                    ? (string) $workspaceState['headRevisionId']
                    : null,
                'lastRecordedEventId' => $lastRecordedEventId,
                'scopeId' => $scopeId,
                'hasServerDraft' => $hasServerDraft,
                // The default workspace ($scopeId === null) always has the full
                // lifecycle. A1/P4-profile: a profile-branch page becomes writable
                // (server DRAFT + discard, scope-routed to the per-branch projection)
                // only under BOTH flags — es_profile_pages (the shadow Document
                // exists) and profile_writable (the cutover lever). Branch PUBLISH is
                // NOT scope-correct yet, so the studio keeps Publish disabled for
                // scoped pages until the branch-publish slice lands.
                'writable' => $this->branchPageWritable($scopeId),
                // A1/P4-profile body PRODUCER gate — the studio sends the canvas
                // body on "Save draft" ONLY when this is true. Off (default) keeps
                // drafts metadata-only (the controller PROHIBITS a body snapshot
                // when es_draft_body is off, so sending one would 422). Requires the
                // per-draft body machinery (es_draft_body) AND the ES page path
                // (es_profile_pages).
                'draftBody' => (bool) config('photon.es_draft_body', false)
                    && (bool) config('photon.es_profile_pages', false),
            ],
            [
                ...$presenceTracker->issueSession(
                    pageKey: $pageKey,
                    documentId: $documentId,
                    bodyAggregateId: $bodyAggregateId,
                    locale: $normalizedLocale,
                    actor: $this->resolveWorkspaceActor($request),
                ),
                'presenceEndpoint' => sprintf(
                    '/api/photon/v1/pages/%s/presence',
                    rawurlencode($pageKey),
                ),
            ],
        ];
    }

    private function normalizeLastRecordedEventId(?string $lastRecordedEventId): ?string
    {
        $token = trim((string) $lastRecordedEventId);

        return $token === '' ? null : $token;
    }

    /**
     * The default workspace ($scopeId === null) is always writable. A1/P4-profile:
     * a profile-branch page becomes writable (server draft + discard + PUBLISH, all
     * scope-routed to the per-branch projection) only under BOTH cutover flags.
     * Negated flag-guard form to match the package's phpstan-clean pattern (see
     * PhotonPageManager::maybeServeEsProfileBody). Branch PUBLISH is scope-correct
     * (PublishDocumentHandler::publishBranchDraft promotes the per-branch row); the
     * studio's canPublish enables it once writable && a branch draft exists
     * (metadataBaseline.hasServerDraft) — only restore stays branch-disabled (it has
     * no per-branch projection and would clobber the default workspace).
     */
    private function branchPageWritable(?string $scopeId): bool
    {
        if ($scopeId === null) {
            return true;
        }

        if (! (bool) config('photon.es_profile_pages', false)
            || ! (bool) config('photon.profile_writable', false)) {
            return false;
        }

        return true;
    }
}
