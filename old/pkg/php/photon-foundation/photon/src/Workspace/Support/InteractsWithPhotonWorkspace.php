<?php

namespace Init\Photon\Workspace\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Init\Photon\Workspace\Exceptions\PhotonWorkspaceHeadMismatchException;
use Init\Photon\Workspace\PhotonRequestWorkspaceResolver;

trait InteractsWithPhotonWorkspace
{
    protected function resolveWorkspace(Request $request): \Init\Photon\Workspace\PhotonWorkspace
    {
        return app(PhotonRequestWorkspaceResolver::class)->fromRequest($request);
    }

    protected function resolvePublicWorkspace(
        Request $request,
        string $documentKey = 'pages',
    ): \Init\Photon\Workspace\PhotonWorkspace {
        return app(PhotonRequestWorkspaceResolver::class)->fromPublicRequest(
            $request,
            $documentKey,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveWorkspaceActor(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [
                'id' => 'photon-system',
                'type' => 'system',
                'label' => 'Photon',
            ];
        }

        $identifier = method_exists($user, 'getAuthIdentifier')
            ? $user->getAuthIdentifier()
            : null;
        $label = method_exists($user, 'getAttribute')
            ? ($user->getAttribute('name') ?? $user->getAttribute('email'))
            : null;

        return [
            'id' => is_scalar($identifier) ? (string) $identifier : 'user',
            'type' => 'user',
            'label' => is_string($label) && trim($label) !== '' ? trim($label) : 'User',
        ];
    }

    protected function workspaceHeadMismatchResponse(PhotonWorkspaceHeadMismatchException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'code' => 'photon_workspace_head_mismatch',
            'expectedHeadRevisionId' => $exception->expectedRevisionId,
            'currentHeadRevisionId' => $exception->currentRevisionId,
        ], 409);
    }
}
