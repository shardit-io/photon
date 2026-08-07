<?php

namespace Init\Photon\Profiles\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Http\Support\InteractsWithWebsiteProfileHttp;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Throwable;

class ResolveWebsiteProfileWorkspaceController extends Controller
{
    use InteractsWithWebsiteProfileHttp;

    public function __invoke(
        Request $request,
        WebsiteProfileManager $profiles,
        PhotonAuthorizer $authorizer,
    ): JsonResponse {
        $validated = $request->validate([
            'profileId' => ['nullable', 'string'],
            'branch' => ['nullable', 'string'],
            'revisionId' => ['nullable', 'string'],
            'readonly' => ['nullable', 'boolean'],
        ]);

        $profileId = is_string($validated['profileId'] ?? null)
            ? $validated['profileId']
            : null;

        $this->authorizeProfileRead($request, $authorizer, $profileId);

        $workspace = is_string($validated['profileId'] ?? null)
            ? WebsiteProfileWorkspace::fromArray($validated)
            : null;

        try {
            return response()->json(
                $profiles->workspaceDashboard(
                    $workspace,
                    $this->workspaceDashboardScope($request, $authorizer, $profileId),
                ),
            );
        } catch (Throwable $exception) {
            $this->handleProfileHttpException($exception);
        }
    }
}
