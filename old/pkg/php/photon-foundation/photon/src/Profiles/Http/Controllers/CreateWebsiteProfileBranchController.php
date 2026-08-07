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

class CreateWebsiteProfileBranchController extends Controller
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

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'fromRevisionId' => ['nullable', 'string'],
        ]);

        try {
            $branch = $profiles->createBranch(
                $profile,
                $validated['name'],
                is_string($validated['fromRevisionId'] ?? null)
                    ? $validated['fromRevisionId']
                    : null,
                $this->resolveActor($request),
            );

            return response()->json([
                'branch' => $branch,
                'workspace' => $profiles->workspaceDashboard(
                    new WebsiteProfileWorkspace($profile, $branch['name']),
                    $this->workspaceDashboardScope($request, $authorizer, $profile),
                ),
            ], 201);
        } catch (Throwable $exception) {
            $this->handleProfileHttpException($exception);
        }
    }
}
