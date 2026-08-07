<?php

namespace Init\Photon\Profiles\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Profiles\Http\Support\InteractsWithWebsiteProfileHttp;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Throwable;

class ApplyWebsiteProfileMergeController extends Controller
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
            'sourceBranch' => ['required', 'string'],
            'targetBranch' => ['required', 'string'],
            'strategy' => ['required', 'in:take_source_branch,take_newest_change,manual'],
            'message' => ['nullable', 'string', 'max:255'],
            'expectedSourceHeadRevisionId' => ['nullable', 'string'],
            'expectedTargetHeadRevisionId' => ['nullable', 'string'],
            'manualResolutions' => ['nullable', 'array'],
        ]);

        $this->authorizeProfileMutation($mutationAccess, $profile);

        try {
            return response()->json(
                $profiles->mergeBranches(
                    profileId: $profile,
                    sourceBranch: $validated['sourceBranch'],
                    targetBranch: $validated['targetBranch'],
                    strategy: $validated['strategy'],
                    manualResolutions: is_array($validated['manualResolutions'] ?? null)
                        ? $validated['manualResolutions']
                        : [],
                    actor: $this->resolveActor($request),
                    message: (string) ($validated['message'] ?? sprintf(
                        'Merge %s into %s',
                        $validated['sourceBranch'],
                        $validated['targetBranch'],
                    )),
                    dashboardScope: $this->workspaceDashboardScope($request, $authorizer, $profile),
                    expectedSourceHeadRevisionId: is_string($validated['expectedSourceHeadRevisionId'] ?? null)
                        ? $validated['expectedSourceHeadRevisionId']
                        : null,
                    expectedTargetHeadRevisionId: is_string($validated['expectedTargetHeadRevisionId'] ?? null)
                        ? $validated['expectedTargetHeadRevisionId']
                        : null,
                ),
            );
        } catch (Throwable $exception) {
            $this->handleProfileHttpException($exception);
        }
    }
}
