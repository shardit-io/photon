<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class ExecuteVersionedStateCommandController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'aggregateType' => ['nullable', 'string'],
            'aggregateId' => ['nullable', 'string'],
            'command' => ['required', 'string'],
        ]);

        return response()->json([
            'ok' => false,
            'code' => 'versioned_state_command_endpoint_required',
            'message' => 'Versioned-state commands must be owned by the aggregate package. Pass a package command endpoint for this action.',
            'aggregateType' => $validated['aggregateType'] ?? null,
            'aggregateId' => $validated['aggregateId'] ?? null,
            'command' => $validated['command'],
        ], 422);
    }
}
