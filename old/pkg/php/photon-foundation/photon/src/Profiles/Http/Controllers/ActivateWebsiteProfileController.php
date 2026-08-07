<?php

namespace Init\Photon\Profiles\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Http\Support\InteractsWithWebsiteProfileHttp;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Throwable;

class ActivateWebsiteProfileController extends Controller
{
    use InteractsWithWebsiteProfileHttp;

    public function __invoke(
        Request $request,
        string $profile,
        WebsiteProfileManager $profiles,
        PhotonAuthorizer $authorizer,
        PhotonMutationAccess $mutationAccess,
    ): JsonResponse {
        $this->authorizeProfileMutation($mutationAccess, $profile);

        try {
            $projection = $profiles->activateProfile($profile, $this->resolveActor($request));
            $activeWorkspace = $profiles->activeWorkspace($profile);

            return response()->json([
                'projection' => $projection['workspace'] ?? $projection,
                'workspace' => $profiles->workspaceDashboard(
                    WebsiteProfileWorkspace::fromArray($activeWorkspace),
                    $this->workspaceDashboardScope($request, $authorizer, $profile),
                ),
            ]);
        } catch (Throwable $exception) {
            $this->handleProfileHttpException($exception);
        }
    }
}
