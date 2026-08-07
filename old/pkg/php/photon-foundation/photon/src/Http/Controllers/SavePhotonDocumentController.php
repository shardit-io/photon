<?php

namespace Init\Photon\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Storage\PhotonDocumentStore;
use Init\Photon\Workspace\Exceptions\PhotonWorkspaceHeadMismatchException;
use Init\Photon\Workspace\Support\InteractsWithPhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;

class SavePhotonDocumentController extends Controller
{
    use InteractsWithPhotonWorkspace;

    public function __invoke(
        Request $request,
        string $document,
        PhotonAuthorizer $authorizer,
        PhotonDocumentStore $documentStore,
        PhotonWorkspaceVersioningBridge $versioningBridge,
    ): JsonResponse {
        abort_unless($authorizer->canManage($request, $document), 403, 'You are not allowed to manage this Photon document.');

        $validated = $request->validate([
            'document' => ['required', 'array'],
            'expectedHeadRevisionId' => ['nullable', 'string'],
            'commitMessage' => ['nullable', 'string', 'max:255'],
            'saveMode' => ['nullable', 'in:manual,autosave'],
        ]);

        $workspace = $this->resolveWorkspace($request);
        if ($workspace->profileId !== null && ! is_string($validated['expectedHeadRevisionId'] ?? null)) {
            abort(422, 'expectedHeadRevisionId is required for profile workspaces.');
        }

        try {
            $payload = PhotonDocumentData::createFromPayload($validated['document']);
            $saved = $documentStore->save($document, $payload, workspace: $workspace);
            $commit = $versioningBridge->commitPendingSnapshot(
                $workspace,
                $validated['expectedHeadRevisionId'] ?? null,
                $this->resolveWorkspaceActor($request),
                (string) ($validated['commitMessage'] ?? 'Save Photon document'),
                [
                    'saveMode' => (string) ($validated['saveMode'] ?? 'manual'),
                    'paths' => ['documents/' . $document],
                ],
            );
        } catch (PhotonWorkspaceHeadMismatchException $exception) {
            return $this->workspaceHeadMismatchResponse($exception);
        }
        $workspaceState = $versioningBridge->describe($workspace);

        return response()->json([
            'workspace' => $workspaceState['workspace'],
            'capabilities' => $workspaceState['capabilities'],
            'document' => $saved->toArray(),
            'revision' => $commit['revision'] ?? null,
        ]);
    }
}
