<?php

namespace Init\Photon\Workspace;

use Closure;

class PhotonWorkspaceContext
{
    protected PhotonWorkspace $workspace;

    public function __construct()
    {
        $this->workspace = new PhotonWorkspace();
    }

    public function current(): PhotonWorkspace
    {
        return $this->workspace;
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function run(PhotonWorkspace $workspace, Closure $callback): mixed
    {
        $previous = $this->workspace;
        $this->workspace = $workspace;

        try {
            return $callback();
        } finally {
            $this->workspace = $previous;
        }
    }
}
