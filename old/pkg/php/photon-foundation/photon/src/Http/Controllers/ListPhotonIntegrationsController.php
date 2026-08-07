<?php

namespace Init\Photon\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Init\Photon\Registry\PhotonIntegrationRegistry;

class ListPhotonIntegrationsController extends Controller
{
    public function __invoke(
        PhotonIntegrationRegistry $integrationRegistry,
    ): JsonResponse {
        return response()->json([
            'integrations' => $integrationRegistry->toArray(),
        ]);
    }
}
