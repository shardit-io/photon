<?php

namespace Init\Photon\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotRejected;
use Init\Photon\Pages\Crdt\PresenceTracker;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\Workspace\Exceptions\PhotonWorkspaceHeadMismatchException;
use Init\Photon\Workspace\Support\InteractsWithPhotonWorkspace;

class SavePhotonPageController extends Controller
{
    use InteractsWithPhotonWorkspace;

    public function __invoke(
        Request $request,
        string $page,
        PhotonMutationAccess $mutationAccess,
        PhotonPageManager $pageManager,
        PhotonAuthorizer $authorizer,
        PresenceTracker $presenceTracker,
        EventSourcedStaticPageRepository $staticPages,
    ): JsonResponse {
        $pageKey = rawurldecode($page);
        $eventActor = $mutationAccess->authorize($pageKey);

        $validated = $request->validate([
            'path' => ['nullable', 'string'],
            'resources' => ['nullable', 'array'],
            'pageSettings' => ['nullable', 'array'],
            'site' => ['nullable', 'array'],
            'document' => ['required', 'array'],
            'bodySnapshot' => ['nullable', 'array'],
            'bodySnapshot.locale' => ['required_with:bodySnapshot', 'string', 'max:32'],
            'bodySnapshot.temporaryUploadId' => ['required_with:bodySnapshot', 'string', 'max:255'],
            'expectedAggregateVersion' => ['nullable', 'integer', 'min:0'],
            'expectedHeadRevisionId' => ['nullable', 'string'],
            'commitMessage' => ['nullable', 'string', 'max:255'],
            'saveMode' => ['nullable', 'in:manual,autosave'],
        ]);

        $workspace = $this->resolveWorkspace($request);
        if ($workspace->profileId !== null && ! is_string($validated['expectedHeadRevisionId'] ?? null)) {
            abort(422, 'expectedHeadRevisionId is required for profile workspaces.');
        }

        $payload = PhotonDocumentData::createFromPayload($validated['document']);
        try {
            $saved = $pageManager->savePage(
                $pageKey,
                $payload,
                $validated['resources'] ?? [],
                $validated['pageSettings'] ?? [],
                $validated['site'] ?? [],
                $validated['path'] ?? null,
                $workspace,
                isset($validated['expectedAggregateVersion']) ? (int) $validated['expectedAggregateVersion'] : null,
                $validated['expectedHeadRevisionId'] ?? null,
                (string) ($validated['commitMessage'] ?? 'Save Photon page'),
                (string) ($validated['saveMode'] ?? 'manual'),
                $this->resolveWorkspaceActor($request),
                $eventActor,
                isset($validated['bodySnapshot'])
                    ? DocumentBodySnapshotInput::fromTemporaryUpload(
                        (string) $validated['bodySnapshot']['locale'],
                        (string) $validated['bodySnapshot']['temporaryUploadId'],
                    )
                    : null,
            );
        } catch (DocumentBodySnapshotRejected $exception) {
            return response()->json([
                'code' => 'document_body_snapshot_rejected',
                'message' => $exception->getMessage(),
            ], 422);
        } catch (ConcurrencyException $exception) {
            [$metadataBaseline, $collaboration, $currentDocument] = $this->eventSourcedConflictPayload(
                $request,
                $pageKey,
                $workspace,
                $authorizer,
                $presenceTracker,
                $staticPages,
            );

            return response()->json([
                'code' => 'photon_concurrency_conflict',
                'message' => $exception->getMessage(),
                'aggregateType' => $exception->aggregateType,
                'aggregateId' => $exception->aggregateId,
                'expectedAggregateVersion' => $exception->expectedVersion,
                'actualAggregateVersion' => $exception->actualVersion,
                'metadataBaseline' => $metadataBaseline,
                'collaboration' => $collaboration,
                'currentDocument' => $currentDocument,
            ], 409);
        } catch (PhotonWorkspaceHeadMismatchException $exception) {
            return $this->workspaceHeadMismatchResponse($exception);
        }

        $lastRecordedEventId = app(CausationContext::class)->lastRecordedEventId();
        [$metadataBaseline, $collaboration] = $this->eventSourcedCollaborationPayload(
            $request,
            $pageKey,
            $saved['workspace'] ?? null,
            $authorizer,
            $presenceTracker,
            $lastRecordedEventId,
        );

        return response()->json([
            'workspace' => $saved['workspace'],
            'capabilities' => $saved['capabilities'],
            'page' => $saved['page'],
            'document' => $saved['document']->toArray(),
            'resources' => $saved['resources'],
            'pageSettings' => $saved['pageSettings'],
            'runtimeData' => $saved['runtimeData'],
            'site' => $saved['site'],
            'revision' => $saved['revision'] ?? null,
            'metadataBaseline' => $metadataBaseline,
            'collaboration' => $collaboration,
            'pages' => $saved['pages'],
            'lastRecordedEventId' => $lastRecordedEventId,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $workspaceState
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private function eventSourcedCollaborationPayload(
        Request $request,
        string $pageKey,
        ?array $workspaceState,
        PhotonAuthorizer $authorizer,
        PresenceTracker $presenceTracker,
        ?string $lastRecordedEventId,
    ): array {
        if ($pageKey === '' || ! $authorizer->canManage($request, $pageKey)) {
            return [null, null];
        }

        $view = DocumentView::query()
            ->where('page_key', $pageKey)
            ->first();

        if (
            $view === null
            || ! is_string($view->body_aggregate_id)
            || trim($view->body_aggregate_id) === ''
        ) {
            return [null, null];
        }

        $locale = trim(strtolower((string) app()->getLocale()));
        $normalizedLocale = $locale === '' ? 'en' : $locale;

        return [
            [
                'documentId' => (string) $view->id,
                'expectedAggregateVersion' => (int) ($view->aggregate_version ?? 0),
                'expectedHeadRevisionId' => is_string($workspaceState['headRevisionId'] ?? null)
                    ? (string) $workspaceState['headRevisionId']
                    : null,
                'lastRecordedEventId' => $lastRecordedEventId,
            ],
            [
                ...$presenceTracker->issueSession(
                    pageKey: $pageKey,
                    documentId: (string) $view->id,
                    bodyAggregateId: (string) $view->body_aggregate_id,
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

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string, mixed>|null}
     */
    private function eventSourcedConflictPayload(
        Request $request,
        string $pageKey,
        \Init\Photon\Workspace\PhotonWorkspace $workspace,
        PhotonAuthorizer $authorizer,
        PresenceTracker $presenceTracker,
        EventSourcedStaticPageRepository $staticPages,
    ): array {
        [$metadataBaseline, $collaboration] = $this->eventSourcedCollaborationPayload(
            $request,
            $pageKey,
            app(\Init\Photon\Workspace\PhotonWorkspaceVersioningBridge::class)->describe($workspace)['workspace'] ?? null,
            $authorizer,
            $presenceTracker,
            null,
        );

        $currentDocument = $staticPages->findByPageKey($pageKey);

        return [
            $metadataBaseline,
            $collaboration,
            $currentDocument?->toArray(),
        ];
    }
}
