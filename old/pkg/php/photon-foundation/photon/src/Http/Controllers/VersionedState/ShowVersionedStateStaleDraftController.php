<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;

final class ShowVersionedStateStaleDraftController extends Controller
{
    public function __invoke(
        Request $request,
        VersionedStateStudioPayloads $payloads,
        StaleDraftDetector $drafts,
        ReleaseMutationGuard $guard,
    ): JsonResponse {
        $validated = $request->validate([
            'aggregateType' => ['nullable', 'string'],
            'aggregateId' => ['nullable', 'string'],
            'documentKey' => ['nullable', 'string'],
            'pageKey' => ['nullable', 'string'],
            'releaseId' => ['nullable', 'string'],
        ]);
        $aggregate = $payloads->resolveAggregate($validated);
        if (isset($validated['releaseId'])) {
            $guard->authorize();
        }

        $resolution = $drafts->resolve(
            $aggregate['aggregateType'],
            $aggregate['aggregateId'],
            isset($validated['releaseId']) ? (string) $validated['releaseId'] : null,
        );

        return response()->json([
            'staleDraft' => $payloads->staleDraft($resolution),
        ]);
    }
}
