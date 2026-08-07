<?php

namespace Init\Photon\Profiles\Http\Support;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Profiles\Data\WebsiteProfileDashboardScope;
use Init\Photon\Profiles\Exceptions\LockedProfileBranchException;
use Init\Photon\Profiles\Exceptions\ProfileBranchAlreadyExistsException;
use Init\Photon\Profiles\Exceptions\ProfileBranchDirectWritesForbiddenException;
use Init\Photon\Profiles\Exceptions\ProfileBranchHeadMismatchException;
use Init\Photon\Profiles\Exceptions\ProfileRevisionReadonlyException;
use Init\Photon\Profiles\Exceptions\ProfileWorkspaceNotFoundException;
use InvalidArgumentException;
use Throwable;

trait InteractsWithWebsiteProfileHttp
{
    protected function authorizeProfileRead(
        Request $request,
        PhotonAuthorizer $authorizer,
        ?string $profileId = null,
    ): void {
        abort_unless(
            $authorizer->canManage($request, $this->profileAuthorizationKey($profileId)),
            403,
            'You are not allowed to manage this Photon profile.',
        );
    }

    protected function authorizeProfileMutation(
        PhotonMutationAccess $mutationAccess,
        ?string $profileId = null,
    ): void {
        $mutationAccess->authorize($this->profileAuthorizationKey($profileId));
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveActor(Request $request): array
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
        $email = method_exists($user, 'getAttribute')
            ? $user->getAttribute('email')
            : null;

        return [
            'id' => is_scalar($identifier) ? (string) $identifier : 'user',
            'type' => 'user',
            'label' => is_string($label) && trim($label) !== '' ? trim($label) : 'User',
            'email' => is_string($email) && trim($email) !== '' ? trim($email) : null,
        ];
    }

    protected function profileAuthorizationKey(?string $profileId = null): string
    {
        $normalizedProfileId = trim((string) $profileId);

        if ($normalizedProfileId === '') {
            return 'profiles';
        }

        return 'profile:'.$normalizedProfileId;
    }

    protected function workspaceDashboardScope(
        Request $request,
        PhotonAuthorizer $authorizer,
        ?string $profileId = null,
    ): WebsiteProfileDashboardScope {
        if ($authorizer->canManage($request, $this->profileAuthorizationKey())) {
            return WebsiteProfileDashboardScope::collection();
        }

        $normalizedProfileId = trim((string) $profileId);

        return WebsiteProfileDashboardScope::profiles(
            $normalizedProfileId === '' ? [] : [$normalizedProfileId],
        );
    }

    protected function handleProfileHttpException(Throwable $exception): never
    {
        if (
            $exception instanceof ProfileWorkspaceNotFoundException
            || $exception instanceof ModelNotFoundException
        ) {
            abort(404, $exception->getMessage());
        }

        if (
            $exception instanceof ProfileBranchAlreadyExistsException
            || $exception instanceof ProfileBranchHeadMismatchException
            || $exception instanceof LockedProfileBranchException
            || $exception instanceof ProfileBranchDirectWritesForbiddenException
            || $exception instanceof ProfileRevisionReadonlyException
        ) {
            abort(409, $exception->getMessage());
        }

        if ($exception instanceof InvalidArgumentException) {
            abort(422, $exception->getMessage());
        }

        throw $exception;
    }
}
