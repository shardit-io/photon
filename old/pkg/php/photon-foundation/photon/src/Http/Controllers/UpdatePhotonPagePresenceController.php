<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Crdt\PresenceTracker;

final class UpdatePhotonPagePresenceController extends Controller
{
    public function __invoke(
        Request $request,
        string $page,
        PhotonMutationAccess $mutationAccess,
        PresenceTracker $tracker,
    ): JsonResponse {
        $pageKey = rawurldecode($page);
        $mutationAccess->authorize($pageKey);

        $validated = $request->validate([
            'sessionToken' => ['required', 'string'],
            'sessionId' => ['required', 'string', 'max:255'],
            'action' => ['required', 'in:connect,heartbeat,disconnect'],
            'editingTarget' => ['nullable', 'string', 'max:120'],
            'target' => ['nullable', 'array'],
            'target.kind' => ['nullable', 'string', 'max:40'],
            'target.label' => ['nullable', 'string', 'max:120'],
            'target.blockId' => ['nullable', 'string', 'max:255'],
            'target.fieldPath' => ['nullable', 'string', 'max:255'],
            'target.path' => ['nullable', 'string', 'max:255'],
            'cursor' => ['nullable', 'array'],
            'cursor.updatedAt' => ['nullable', 'string', 'max:64'],
            'cursor.target' => ['nullable', 'array'],
            'cursor.target.kind' => ['nullable', 'string', 'max:40'],
            'cursor.target.label' => ['nullable', 'string', 'max:120'],
            'cursor.target.blockId' => ['nullable', 'string', 'max:255'],
            'cursor.target.fieldPath' => ['nullable', 'string', 'max:255'],
            'cursor.target.path' => ['nullable', 'string', 'max:255'],
        ]);

        $target = is_array($validated['target'] ?? null) ? $validated['target'] : null;
        $cursor = is_array($validated['cursor'] ?? null) ? $validated['cursor'] : null;
        $action = (string) $validated['action'];

        $participants = match ($action) {
            'connect' => $tracker->connect(
                (string) $validated['sessionToken'],
                (string) $validated['sessionId'],
                is_string($validated['editingTarget'] ?? null) ? $validated['editingTarget'] : null,
                $target,
                $cursor,
            ),
            'heartbeat' => $tracker->heartbeat(
                (string) $validated['sessionToken'],
                (string) $validated['sessionId'],
                is_string($validated['editingTarget'] ?? null) ? $validated['editingTarget'] : null,
                $target,
                $cursor,
            ),
            'disconnect' => tap(
                [],
                function () use ($tracker, $validated): void {
                    $tracker->disconnect(
                        (string) $validated['sessionToken'],
                        (string) $validated['sessionId'],
                    );
                },
            ),
            default => abort(422, 'Unsupported presence action.'),
        };

        return response()->json([
            'participants' => $participants,
        ]);
    }
}
