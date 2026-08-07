<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Releases\ReleaseContentsProjection;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;

final class ListVersionedStateReleaseContentsController extends Controller
{
    public function __invoke(
        string $release,
        VersionedStateStudioPayloads $payloads,
        ReleaseMutationGuard $guard,
    ): JsonResponse
    {
        $guard->authorize();

        /** @var Collection<int, ReleaseContentsProjection> $contents */
        $contents = ReleaseContentsProjection::query()
            ->where('release_id', $release)
            ->orderBy('aggregate_type')
            ->orderBy('aggregate_id')
            ->get();

        return response()->json([
            'contents' => $contents
                ->map(fn (ReleaseContentsProjection $content): array => $payloads->releaseContent($content))
                ->values()
                ->all(),
        ]);
    }
}
