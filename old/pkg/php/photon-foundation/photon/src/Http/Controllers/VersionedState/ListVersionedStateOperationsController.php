<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\VersionedState\Operations\OperationView;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;

final class ListVersionedStateOperationsController extends Controller
{
    public function __invoke(Request $request, VersionedStateStudioPayloads $payloads): JsonResponse
    {
        $validated = $request->validate([
            'aggregateType' => ['nullable', 'string'],
            'aggregateId' => ['nullable', 'string'],
        ]);

        $query = OperationView::query()->orderByDesc('started_at')->orderByDesc('id');

        if (isset($validated['aggregateType'], $validated['aggregateId'])) {
            $query->where(static function ($scope) use ($validated): void {
                $scope
                    ->where('parameters->aggregate_type', (string) $validated['aggregateType'])
                    ->where('parameters->aggregate_id', (string) $validated['aggregateId']);
            });
        }

        /** @var Collection<int, OperationView> $operations */
        $operations = $query->limit(100)->get();

        return response()->json([
            'operations' => $operations
                ->map(fn (OperationView $operation): array => $payloads->operation($operation))
                ->values()
                ->all(),
        ]);
    }
}
