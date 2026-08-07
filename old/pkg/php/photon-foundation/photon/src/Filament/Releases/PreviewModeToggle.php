<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases;

use Illuminate\Http\Request;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Releases\ReleaseView;

final class PreviewModeToggle
{
    public const QUERY_KEY = 'photonRelease';
    private const RESOLVED_RELEASE_ID_ATTRIBUTE = '_photon_resolved_release_id';
    private const RESOLVED_RELEASE_KNOWN_ATTRIBUTE = '_photon_resolved_release_known';

    public function __construct(
        private readonly ReleaseMutationGuard $guard,
    ) {}

    public function fromRequest(?Request $request = null): ?string
    {
        $request ??= request();
        $releaseId = trim((string) $request->query(self::QUERY_KEY, $request->route(self::QUERY_KEY, '')));

        return $releaseId === '' ? null : $releaseId;
    }

    public function activeFromRequest(?Request $request = null): ?string
    {
        $request ??= request();

        if ($request->attributes->get(self::RESOLVED_RELEASE_KNOWN_ATTRIBUTE) === true) {
            $releaseId = $request->attributes->get(self::RESOLVED_RELEASE_ID_ATTRIBUTE);

            return is_string($releaseId) && $releaseId !== '' ? $releaseId : null;
        }

        $releaseId = $this->fromRequest($request);

        if ($releaseId === null) {
            return null;
        }

        $this->guard->authorize();

        $status = ReleaseView::query()
            ->whereKey($releaseId)
            ->value('status');

        return $this->rememberResolvedRelease(
            in_array($status, [Release::STATUS_DRAFT, Release::STATUS_SCHEDULED], true)
                ? $releaseId
                : null,
            request: $request,
        );
    }

    public function rememberResolvedRelease(?string $releaseId, ?Request $request = null): ?string
    {
        $request ??= request();
        $request->attributes->set(self::RESOLVED_RELEASE_KNOWN_ATTRIBUTE, true);
        $request->attributes->set(self::RESOLVED_RELEASE_ID_ATTRIBUTE, $releaseId);

        return $releaseId;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function applyToParameters(array $parameters, ?string $releaseId = null): array
    {
        $releaseId ??= $this->activeFromRequest();

        if ($releaseId === null || $releaseId === '') {
            unset($parameters[self::QUERY_KEY]);

            return $parameters;
        }

        $parameters[self::QUERY_KEY] = $releaseId;

        return $parameters;
    }
}
