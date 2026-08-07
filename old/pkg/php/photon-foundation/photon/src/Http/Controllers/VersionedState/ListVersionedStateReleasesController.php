<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;

final class ListVersionedStateReleasesController extends Controller
{
    public function __invoke(
        Request $request,
        VersionedStateStudioPayloads $payloads,
        ReleaseMutationGuard $guard,
    ): JsonResponse
    {
        $guard->authorize();

        $validated = $request->validate([
            'status' => ['nullable', 'string'],
            'aggregateType' => ['nullable', 'string'],
            'aggregateId' => ['nullable', 'string'],
        ]);

        /** @var Builder<ReleaseView> $query */
        $query = ReleaseView::query()->with('contents')->orderByDesc('updated_at');

        if (isset($validated['status'])) {
            $query->where('status', (string) $validated['status']);
        }

        if (isset($validated['aggregateType'], $validated['aggregateId'])) {
            $query->whereHas('contents', static function ($contents) use ($validated): void {
                $contents
                    ->where('aggregate_type', (string) $validated['aggregateType'])
                    ->where('aggregate_id', (string) $validated['aggregateId']);
            });
        }

        /** @var Collection<int, ReleaseView> $releases */
        $releases = $query->limit(100)->get();

        return response()->json([
            'releases' => $releases
                ->map(fn (ReleaseView $release): array => $payloads->release($release))
                ->values()
                ->all(),
        ]);
    }
}
