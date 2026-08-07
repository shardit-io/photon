<?php

namespace App\TemporaryUploads;

use Illuminate\Http\Request;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadAuthorizer;
use Init\Photon\Contracts\PhotonAuthorizer;

class AppTemporaryUploadAuthorizer implements TemporaryUploadAuthorizer
{
    public function __construct(
        private readonly PhotonAuthorizer $photonAuthorizer,
    ) {}

    public function canStore(Request $request, ?string $context, array $metadata): bool
    {
        if ($context !== 'photon') {
            return true;
        }

        return $this->photonAuthorizer->canManage(
            $request,
            $this->resolvePhotonScope($metadata),
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function resolvePhotonScope(array $metadata): string
    {
        foreach (['documentKey', 'pageKey', 'documentId'] as $candidate) {
            $scope = $metadata[$candidate] ?? null;

            if (is_string($scope) && $scope !== '') {
                return $scope;
            }
        }

        return 'temporary-upload';
    }
}
