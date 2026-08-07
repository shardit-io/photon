<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\VersionedState\EventStore;

final class DbImportedProfileBranchReader implements ImportedProfileBranchReader
{
    public function exists(string $profileId, string $branchName): bool
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', ProfileAggregate::TYPE)
            ->where('aggregate_id', $profileId)
            ->where('event_type', ProfileBranchImported::class)
            ->tap(fn (QueryBuilder $query): QueryBuilder => $this->whereImportedBranchName($query, $branchName))
            ->exists();
    }

    public function branchesByName(string $profileId): array
    {
        $branchesByName = [];

        collect($this->latestImportedBranchPayloadRows($profileId))
            ->each(function (object $row) use (&$branchesByName, $profileId): void {
                /** @var array<string, mixed> $payload */
                $payload = json_decode((string) $row->payload, true, flags: JSON_THROW_ON_ERROR);
                $name = (string) ($payload['branchName'] ?? 'main');
                $branchesByName[$name] = [
                    'legacy_branch_id' => $payload['legacyBranchId'] ?? null,
                    'profile_id' => $profileId,
                    'name' => $name,
                    'head_revision_id' => $payload['headRevisionId'] ?? null,
                    'created_from_revision_id' => $payload['createdFromRevisionId'] ?? null,
                    'is_main' => $payload['isMain'] ?? false,
                    'is_locked' => $payload['isLocked'] ?? false,
                    'direct_write_policy' => $payload['directWritePolicy'] ?? null,
                ];
            });

        return $branchesByName;
    }

    public function mainBranchPoliciesByProfileIds(array $profileIds): array
    {
        $profileIds = array_values(array_filter(
            array_unique($profileIds),
            static fn (string $profileId): bool => $profileId !== '',
        ));

        if ($profileIds === []) {
            return [];
        }

        $policiesByProfileId = [];

        if (DB::connection()->getDriverName() === 'pgsql') {
            // The imported-main fallback reads photon_events directly; there is
            // no secondary policy table on this path.
            DB::table(EventStore::TABLE)
                ->selectRaw(sprintf(
                    'DISTINCT ON (aggregate_id) aggregate_id, %s AS direct_write_policy',
                    $this->importedDirectWritePolicySelect('payload'),
                ))
                ->where('aggregate_type', ProfileAggregate::TYPE)
                ->whereIn('aggregate_id', $profileIds)
                ->where('event_type', ProfileBranchImported::class)
                ->tap(fn (QueryBuilder $builder): QueryBuilder => $this->whereImportedBranchName($builder, 'main'))
                ->orderBy('aggregate_id')
                ->orderByDesc('append_order')
                ->get()
                ->each(function (object $row) use (&$policiesByProfileId): void {
                    $policiesByProfileId[(string) $row->aggregate_id] = ProfileBranchDirectWritePolicy::normalizeForRead(
                        $row->direct_write_policy ?? null,
                    );
                });

            return $policiesByProfileId;
        }

        $latestImportedMainRows = DB::table(EventStore::TABLE)
            ->selectRaw('aggregate_id, MAX(append_order) as latest_append_order')
            ->where('aggregate_type', ProfileAggregate::TYPE)
            ->whereIn('aggregate_id', $profileIds)
            ->where('event_type', ProfileBranchImported::class)
            ->tap(fn (QueryBuilder $builder): QueryBuilder => $this->whereImportedBranchName($builder, 'main'))
            ->groupBy('aggregate_id');

        DB::table(EventStore::TABLE.' as imported_main_branches')
            ->joinSub($latestImportedMainRows, 'latest_imported_main_branches', function ($join): void {
                $join->on('imported_main_branches.aggregate_id', '=', 'latest_imported_main_branches.aggregate_id')
                    ->on('imported_main_branches.append_order', '=', 'latest_imported_main_branches.latest_append_order');
            })
            ->orderBy('imported_main_branches.aggregate_id')
            ->selectRaw(sprintf(
                'imported_main_branches.aggregate_id, %s AS direct_write_policy',
                $this->importedDirectWritePolicySelect('imported_main_branches.payload'),
            ))
            ->get()
            ->each(function (object $row) use (&$policiesByProfileId): void {
                $policiesByProfileId[(string) $row->aggregate_id] = ProfileBranchDirectWritePolicy::normalizeForRead(
                    $row->direct_write_policy ?? null,
                );
            });

        return $policiesByProfileId;
    }

    private function whereImportedBranchName(QueryBuilder $query, string $branchName): QueryBuilder
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            return $query->whereRaw("jsonb_extract_path_text(payload, 'branchName') = ?", [$branchName]);
        }

        return $query->where('payload->branchName', $branchName);
    }

    /**
     * @return list<object{payload: string, branch_name?: string}>
     */
    private function latestImportedBranchPayloadRows(string $profileId): array
    {
        $branchNameSelect = $this->importedBranchNameSelect('payload');

        if (DB::connection()->getDriverName() === 'pgsql') {
            return DB::table(EventStore::TABLE)
                ->selectRaw(sprintf(
                    'DISTINCT ON (%1$s) payload, %1$s AS branch_name',
                    $branchNameSelect,
                ))
                ->where('aggregate_type', ProfileAggregate::TYPE)
                ->where('aggregate_id', $profileId)
                ->where('event_type', ProfileBranchImported::class)
                ->orderByRaw($branchNameSelect)
                ->orderByDesc('append_order')
                ->get()
                ->all();
        }

        $latestImportedBranches = DB::table(EventStore::TABLE)
            ->selectRaw(sprintf(
                'aggregate_id, %s AS branch_name, MAX(append_order) AS latest_append_order',
                $branchNameSelect,
            ))
            ->where('aggregate_type', ProfileAggregate::TYPE)
            ->where('aggregate_id', $profileId)
            ->where('event_type', ProfileBranchImported::class)
            ->groupBy('aggregate_id')
            ->groupByRaw($branchNameSelect);

        return DB::table(EventStore::TABLE.' as imported_branches')
            ->joinSub($latestImportedBranches, 'latest_imported_branches', function ($join): void {
                $join->on('imported_branches.aggregate_id', '=', 'latest_imported_branches.aggregate_id')
                    ->on('imported_branches.append_order', '=', 'latest_imported_branches.latest_append_order');
            })
            ->where('imported_branches.aggregate_type', ProfileAggregate::TYPE)
            ->where('imported_branches.aggregate_id', $profileId)
            ->where('imported_branches.event_type', ProfileBranchImported::class)
            ->orderBy('latest_imported_branches.branch_name')
            ->selectRaw('imported_branches.payload, latest_imported_branches.branch_name')
            ->get()
            ->all();
    }

    private function importedBranchNameSelect(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => sprintf("jsonb_extract_path_text(%s, 'branchName')", $column),
            'sqlite' => sprintf("json_extract(%s, '$.branchName')", $column),
            'sqlsrv' => sprintf("JSON_VALUE(%s, '$.branchName')", $column),
            default => sprintf("json_unquote(json_extract(%s, '$.branchName'))", $column),
        };
    }

    private function importedDirectWritePolicySelect(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => sprintf("jsonb_extract_path_text(%s, 'directWritePolicy')", $column),
            'sqlite' => sprintf("json_extract(%s, '$.directWritePolicy')", $column),
            'sqlsrv' => sprintf("JSON_VALUE(%s, '$.directWritePolicy')", $column),
            default => sprintf("json_unquote(json_extract(%s, '$.directWritePolicy'))", $column),
        };
    }
}
