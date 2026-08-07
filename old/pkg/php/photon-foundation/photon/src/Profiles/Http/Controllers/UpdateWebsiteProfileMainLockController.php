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

class UpdateWebsiteProfileMainLockController extends Controller
{
    use InteractsWithWebsiteProfileHttp;

    public function __invoke(
        Request $request,
        string $profile,
        WebsiteProfileManager $profiles,
        PhotonAuthorizer $authorizer,
        PhotonMutationAccess $mutationAccess,
    ): JsonResponse {
        $validated = $request->validate([
            'locked' => ['required', 'boolean'],
        ]);

        $this->authorizeProfileMutation($mutationAccess, $profile);

        try {
            $branch = $profiles->lockMainBranch(
                $profile,
                (bool) $validated['locked'],
                $this->resolveActor($request),
            );

            return response()->json([
                'branch' => $branch,
                'workspace' => $profiles->workspaceDashboard(
                    new WebsiteProfileWorkspace($profile, 'main'),
                    $this->workspaceDashboardScope($request, $authorizer, $profile),
                ),
            ]);
        } catch (Throwable $exception) {
            $this->handleProfileHttpException($exception);
        }
    }
}
