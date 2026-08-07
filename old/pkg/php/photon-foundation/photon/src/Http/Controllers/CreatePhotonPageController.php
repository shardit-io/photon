<?php

namespace Init\Photon\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotRejected;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\PresenceTracker;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\Registry\PhotonIntegrationRegistry;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\Workspace\Exceptions\PhotonWorkspaceHeadMismatchException;
use Init\Photon\Workspace\Support\InteractsWithPhotonWorkspace;

class CreatePhotonPageController extends Controller
{
    use InteractsWithPhotonWorkspace;

    public function __invoke(
        Request $request,
        PhotonMutationAccess $mutationAccess,
        PhotonPageManager $pageManager,
        PhotonIntegrationRegistry $integrationRegistry,
        PhotonAuthorizer $authorizer,
        PresenceTracker $presenceTracker,
    ): JsonResponse {
        $eventActor = $mutationAccess->authorize('pages');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'route' => ['required', 'string', 'max:255'],
            'document' => ['nullable', 'array'],
            'pageSettings' => ['nullable', 'array'],
            'site' => ['nullable', 'array'],
            'bodySnapshot' => ['nullable', 'array'],
            'bodySnapshot.locale' => ['required_with:bodySnapshot', 'string', 'max:32'],
            'bodySnapshot.temporaryUploadId' => ['required_with:bodySnapshot', 'string', 'max:255'],
            'expectedHeadRevisionId' => ['nullable', 'string'],
            'commitMessage' => ['nullable', 'string', 'max:255'],
            'saveMode' => ['nullable', 'in:manual,autosave'],
        ]);

        $workspace = $this->resolveWorkspace($request);
        if ($workspace->profileId !== null && ! is_string($validated['expectedHeadRevisionId'] ?? null)) {
            abort(422, 'expectedHeadRevisionId is required for profile workspaces.');
        }

        try {
            $created = $pageManager->createStaticPage(
                $validated['name'],
                $validated['route'],
                $validated['document'] ?? null,
                $validated['pageSettings'] ?? [],
                $validated['site'] ?? [],
                $workspace,
                $validated['expectedHeadRevisionId'] ?? null,
                (string) ($validated['commitMessage'] ?? 'Create Photon page'),
                (string) ($validated['saveMode'] ?? 'manual'),
                $this->resolveWorkspaceActor($request),
                $eventActor,
                isset($validated['bodySnapshot'])
                    ? DocumentBodySnapshotInput::fromTemporaryUpload(
                        (string) $validated['bodySnapshot']['locale'],
                        (string) $validated['bodySnapshot']['temporaryUploadId'],
                        is_string($validated['document']['id'] ?? null)
                            ? (string) $validated['document']['id']
                            : null,
                    )
                    : null,
            );
        } catch (DocumentBodySnapshotRejected $exception) {
            return response()->json([
                'code' => 'document_body_snapshot_rejected',
                'message' => $exception->getMessage(),
            ], 422);
        } catch (PhotonWorkspaceHeadMismatchException $exception) {
            return $this->workspaceHeadMismatchResponse($exception);
        }

        $lastRecordedEventId = app(CausationContext::class)->lastRecordedEventId();
        [$metadataBaseline, $collaboration] = $this->eventSourcedCollaborationPayload(
            $request,
            (string) ($created['page']['key'] ?? ''),
            $created['workspace'] ?? null,
            $authorizer,
            $presenceTracker,
            $lastRecordedEventId,
        );

        return response()->json([
            'workspace' => $created['workspace'],
            'capabilities' => $created['capabilities'],
            'page' => $created['page'],
            'document' => $created['document']->toArray(),
            'resources' => $created['resources'],
            'pageSettings' => $created['pageSettings'],
            'runtimeData' => $created['runtimeData'],
            'site' => $created['site'],
            'revision' => $created['revision'] ?? null,
            'metadataBaseline' => $metadataBaseline,
            'collaboration' => $collaboration,
            'pages' => $pageManager->catalog($workspace),
            'integrations' => $integrationRegistry->toArray(),
            'lastRecordedEventId' => $lastRecordedEventId,
        ], 201);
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
}
