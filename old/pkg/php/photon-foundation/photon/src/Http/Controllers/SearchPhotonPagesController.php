<?php

namespace Init\Photon\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Search\Services\PhotonSearchService;
use Init\Photon\Workspace\Support\InteractsWithPhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;

class SearchPhotonPagesController extends Controller
{
    use InteractsWithPhotonWorkspace;

    public function __invoke(
        Request $request,
        PhotonSearchService $searchService,
        PhotonWorkspaceVersioningBridge $versioningBridge,
    ): JsonResponse {
        $validated = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $workspace = $this->resolvePublicWorkspace($request);
        $workspaceState = $versioningBridge->describe($workspace);

        return response()->json([
            'workspace' => $workspaceState['workspace'],
            'capabilities' => $workspaceState['capabilities'],
            'results' => array_map(
                static function (array $result): array {
                    unset($result['score']);

                    return $result;
                },
                $searchService->search(
                    $validated['query'],
                    (int) ($validated['limit'] ?? 20),
                    $workspace,
                ),
            ),
        ]);
    }
}
