<?php

namespace Init\Photon\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Registry\PhotonIntegrationRegistry;
use Init\Photon\Storage\PhotonDocumentStore;
use Init\Photon\Workspace\Support\InteractsWithPhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;

class ShowPhotonDocumentController extends Controller
{
    use InteractsWithPhotonWorkspace;

    public function __invoke(
        Request $request,
        string $document,
        PhotonDocumentStore $documentStore,
        PhotonIntegrationRegistry $integrationRegistry,
        PhotonWorkspaceVersioningBridge $versioningBridge,
    ): JsonResponse {
        $workspace = $this->resolvePublicWorkspace($request, rawurldecode($document));
        $workspaceState = $versioningBridge->describe($workspace);
        $manifest = $documentStore->find($document, workspace: $workspace);

        abort_if($manifest === null, 404, 'Photon document not found.');

        return response()->json([
            'workspace' => $workspaceState['workspace'],
            'capabilities' => $workspaceState['capabilities'],
            'document' => $manifest->toArray(),
            'integrations' => $integrationRegistry->toArray(),
        ]);
    }
}
