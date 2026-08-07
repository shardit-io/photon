<?php

namespace Init\Photon\Workspace;

use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;

class PhotonRequestWorkspaceResolver
{
    public function __construct(
        protected PhotonWorkspaceResolver $workspaceResolver,
        protected PhotonAuthorizer $authorizer,
    ) {
    }

    public function fromRequest(Request $request): PhotonWorkspace
    {
        return $this->workspaceResolver->fromPayload($this->payloadFromRequest($request));
    }

    public function fromPublicRequest(
        Request $request,
        string $documentKey = 'pages',
    ): PhotonWorkspace {
        if ($this->authorizer->canManage($request, $documentKey)) {
            return $this->fromRequest($request);
        }

        return $this->workspaceResolver->resolve();
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function payloadFromRequest(Request $request): ?array
    {
        $payload = $request->input('workspace');

        if (! is_array($payload)) {
            $payload = $request->query('workspace');
        }

        return is_array($payload) ? $payload : null;
    }
}
