<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;

final class ListVersionedStateHistoryController extends Controller
{
    public function __invoke(Request $request, VersionedStateStudioPayloads $payloads): JsonResponse
    {
        $validated = $request->validate([
            'aggregateType' => ['nullable', 'string'],
            'aggregateId' => ['nullable', 'string'],
            'documentKey' => ['nullable', 'string'],
            'pageKey' => ['nullable', 'string'],
            'filter' => ['nullable', 'in:all,draft,published,release'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'integer', 'min:1'],
            'releaseId' => ['nullable', 'string'],
        ]);

        $aggregate = $payloads->resolveAggregate($validated);
        $limit = max(1, min(100, (int) ($validated['limit'] ?? 30)));
        $query = DB::table(EventStore::TABLE)
            ->where('aggregate_type', $aggregate['aggregateType'])
            ->where('aggregate_id', $aggregate['aggregateId'])
            ->orderByDesc('append_order')
            ->orderByDesc('event_id');

        if (($validated['filter'] ?? null) === 'release') {
            $query->whereNotNull('release_id');
        } elseif (($validated['filter'] ?? null) === 'published') {
            $query->whereNull('release_id');
        }

        if (isset($validated['releaseId'])) {
            $query->where('release_id', (string) $validated['releaseId']);
        }

        if (isset($validated['cursor'])) {
            $query->where('append_order', '<', (int) $validated['cursor']);
        }

        $rows = $query->limit($limit + 1)->get()->all();
        $hasMore = count($rows) > $limit;
        $entries = array_slice($rows, 0, $limit);
        $last = $entries[array_key_last($entries)] ?? null;

        return response()->json([
            'entries' => array_map(
                static fn (object $row): array => $payloads->historyEntry($row),
                $entries,
            ),
            'nextCursor' => $hasMore && $last !== null ? (string) $last->append_order : null,
        ]);
    }
}
