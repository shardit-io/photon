<?php

namespace Init\Photon\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Registry\PhotonIntegrationRegistry;
use Init\Photon\Workspace\Support\InteractsWithPhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;

class ListPhotonPagesController extends Controller
{
    use InteractsWithPhotonWorkspace;

    public function __invoke(
        Request $request,
        PhotonPageManager $pageManager,
        PhotonIntegrationRegistry $integrationRegistry,
        PhotonWorkspaceVersioningBridge $versioningBridge,
    ): JsonResponse {
        $workspace = $this->resolvePublicWorkspace($request);
        $workspaceState = $versioningBridge->describe($workspace);

        return response()->json([
            'workspace' => $workspaceState['workspace'],
            'capabilities' => $workspaceState['capabilities'],
            'pages' => $pageManager->catalog($workspace),
            'integrations' => $integrationRegistry->toArray(),
        ]);
    }
}
