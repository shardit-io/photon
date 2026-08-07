<?php

declare(strict_types=1);

namespace Init\Photon\Profiles\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Profile\Commands\AttachProfileRevisionToRelease;
use Init\Photon\Profiles\Http\Support\InteractsWithWebsiteProfileHttp;
use Init\Photon\VersionedState\CommandBus;

final class AttachProfileRevisionToReleaseController extends Controller
{
    use InteractsWithWebsiteProfileHttp;

    public function __invoke(
        Request $request,
        string $release,
        CommandBus $bus,
        PhotonMutationAccess $mutationAccess,
    ): JsonResponse {
        $profileId = (string) ($request->input('profileId') ?? $request->input('profile_id') ?? '');
        $revisionId = (string) ($request->input('revisionId') ?? $request->input('revision_id') ?? '');

        if ($profileId === '' || $revisionId === '') {
            abort(422, 'profileId and revisionId are required.');
        }

        $this->authorizeProfileMutation($mutationAccess, $profileId);

        $bus->dispatch(new AttachProfileRevisionToRelease(
            profileId: $profileId,
            revisionId: $revisionId,
            releaseId: $release,
            actor: $this->resolveActor($request),
        ));

        return response()->json(['ok' => true]);
    }
}
