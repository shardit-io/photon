<?php

namespace Init\Photon\Profiles\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Data\WebsiteProfileSource;
use Init\Photon\Profiles\Http\Support\InteractsWithWebsiteProfileHttp;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Throwable;

class CreateWebsiteProfileController extends Controller
{
    use InteractsWithWebsiteProfileHttp;

    public function __invoke(
        Request $request,
        WebsiteProfileManager $profiles,
        PhotonAuthorizer $authorizer,
        PhotonMutationAccess $mutationAccess,
    ): JsonResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'key' => ['nullable', 'string', 'max:255'],
            'activate' => ['nullable', 'boolean'],
            'tree' => ['nullable', 'array'],
            'source' => ['required', 'array'],
            'source.type' => ['required', 'in:blank,preset,template,clone-profile'],
            'source.sourceId' => ['nullable', 'string'],
            'source.sourceRevisionId' => ['nullable', 'string'],
        ]);

        $this->authorizeProfileMutation($mutationAccess);

        try {
            $created = $profiles->createProfile(
                name: $validated['name'],
                source: WebsiteProfileSource::fromArray($validated['source']),
                actor: $this->resolveActor($request),
                tree: is_array($validated['tree'] ?? null) ? $validated['tree'] : [],
                key: is_string($validated['key'] ?? null) ? $validated['key'] : null,
                activate: (bool) ($validated['activate'] ?? false),
            );

            return response()->json([
                ...$created,
                'initialRevision' => $created['revision'],
                'workspace' => $profiles->workspaceDashboard(
                    new WebsiteProfileWorkspace(
                        profileId: (string) $created['profile']['id'],
                        branch: (string) $created['branch']['name'],
                    ),
                    $this->workspaceDashboardScope($request, $authorizer, (string) $created['profile']['id']),
                ),
            ], 201);
        } catch (Throwable $exception) {
            $this->handleProfileHttpException($exception);
        }
    }
}
