<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DbProfileBranchProjectionStore implements ProfileBranchProjectionReader, ProfileBranchProjectionWriter
{
    private const TABLE = 'photon_profile_branches';

    /** @var list<string> */
    private const SUPPORTED_NON_MAIN_UPSERT_DRIVERS = ['pgsql', 'sqlite'];

    public function exists(string $profileId, string $branchName): bool
    {
        return DB::table(self::TABLE)
            ->where('profile_id', $profileId)
            ->where('name', $branchName)
            ->exists();
    }

    public function headRevisionId(string $profileId, string $branchName): ?string
    {
        $value = DB::table(self::TABLE)
            ->where('profile_id', $profileId)
            ->where('name', $branchName)
            ->value('head_revision_id');

        return is_scalar($value) ? (string) $value : null;
    }

    public function branch(string $profileId, string $branchName): ?array
    {
        $row = DB::table(self::TABLE)
            ->where('profile_id', $profileId)
            ->where('name', $branchName)
            ->first();

        return $row === null ? null : $this->normalizeRow($row);
    }

    public function branches(string $profileId): array
    {
        return DB::table(self::TABLE)
            ->where('profile_id', $profileId)
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get()
            ->map(fn (object $row): array => $this->normalizeRow($row))
            ->values()
            ->all();
    }

    public function branchesByNames(string $profileId, array $branchNames): array
    {
        if ($branchNames === []) {
            return [];
        }

        return DB::table(self::TABLE)
            ->where('profile_id', $profileId)
            ->whereIn('name', array_values(array_unique($branchNames)))
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->name => $this->normalizeRow($row)])
            ->all();
    }

    public function branchesByProfileIds(array $profileIds): array
    {
        $profileIds = array_values(array_unique($profileIds));

        if ($profileIds === []) {
            return [];
        }

        $branchesByProfileId = [];

        DB::table(self::TABLE)
            ->whereIn('profile_id', $profileIds)
            ->orderBy('profile_id')
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get()
            ->each(function (object $row) use (&$branchesByProfileId): void {
                $profileId = (string) $row->profile_id;
                $branchesByProfileId[$profileId] ??= [];
                $branchesByProfileId[$profileId][] = $this->normalizeRow($row);
            });

        return $branchesByProfileId;
    }

    public function mainBranchPoliciesByProfileIds(array $profileIds): array
    {
        $profileIds = array_values(array_unique($profileIds));

        if ($profileIds === []) {
            return [];
        }

        $policiesByProfileId = [];

        DB::table(self::TABLE)
            ->select(['profile_id', 'direct_write_policy', 'is_main', 'name'])
            ->whereIn('profile_id', $profileIds)
            ->where(function ($query): void {
                $query->where('is_main', true)
                    ->orWhere('name', 'main');
            })
            ->orderBy('profile_id')
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get()
            ->each(function (object $row) use (&$policiesByProfileId): void {
                $profileId = (string) $row->profile_id;

                if (array_key_exists($profileId, $policiesByProfileId)) {
                    return;
                }

                $policiesByProfileId[$profileId] = ProfileBranchDirectWritePolicy::normalizeForRead(
                    $row->direct_write_policy ?? null,
                );
            });

        return $policiesByProfileId;
    }

    public function upsertBranch(
        string $profileId,
        string $name,
        string $headRevisionId,
        string $createdFromRevisionId,
        bool $isMain,
        bool $isLocked,
        array $actor,
        string $ts,
        string $directWritePolicy = 'allowed',
    ): void {
        $normalizedDirectWritePolicy = ProfileBranchDirectWritePolicy::normalizeForStorage($directWritePolicy);
        // @phpstan-ignore-next-line sanctioned branch projection store write boundary.
        DB::table(self::TABLE)->upsert(
            [[
                'id' => (string) Str::uuid(),
                'profile_id' => $profileId,
                'name' => $name,
                'head_revision_id' => $headRevisionId,
                'created_from_revision_id' => $createdFromRevisionId,
                'is_main' => $isMain,
                'is_locked' => $isLocked,
                'direct_write_policy' => $normalizedDirectWritePolicy,
                'created_by' => json_encode($actor, JSON_THROW_ON_ERROR),
                'created_at' => $ts,
                'updated_at' => $ts,
            ]],
            ['profile_id', 'name'],
            [
                'head_revision_id',
                'is_main',
                'is_locked',
                'direct_write_policy',
                'updated_at',
            ],
        );
    }

    public function upsertNonMainBranch(
        string $profileId,
        string $name,
        string $headRevisionId,
        string $createdFromRevisionId,
        array $actor,
        string $ts,
    ): bool {
        $normalizedName = ProfileBranchName::normalize($name);

        if (! ProfileBranchName::isSafeAscii($normalizedName) || ProfileBranchName::isReservedMain($normalizedName)) {
            return false;
        }

        $driver = DB::connection()->getDriverName();
        $this->assertSupportsNonMainBranchUpsertDriver($driver);

        $createdBy = json_encode($actor, JSON_THROW_ON_ERROR);

        return DB::affectingStatement(
            <<<'SQL'
                INSERT INTO photon_profile_branches (
                    id,
                    profile_id,
                    name,
                    head_revision_id,
                    created_from_revision_id,
                    is_main,
                    is_locked,
                    direct_write_policy,
                    created_by,
                    created_at,
                    updated_at
                )
                SELECT
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    false,
                    false,
                    'allowed',
                    ?,
                    ?,
                    ?
                WHERE EXISTS (
                    SELECT 1
                    FROM photon_profile_branches
                    WHERE profile_id = ?
                      AND name = 'main'
                      AND is_main = true
                )
                ON CONFLICT (profile_id, name) DO NOTHING
            SQL,
            [
                (string) Str::uuid(),
                $profileId,
                $normalizedName,
                $headRevisionId,
                $createdFromRevisionId,
                $createdBy,
                $ts,
                $ts,
                $profileId,
            ],
        ) > 0;
    }

    public function updateHeadRevisionId(string $profileId, string $branchName, string $headRevisionId, string $ts): void
    {
        // @phpstan-ignore-next-line sanctioned branch projection store write boundary.
        DB::table(self::TABLE)
            ->where('profile_id', $profileId)
            ->where('name', $branchName)
            ->update([
                'head_revision_id' => $headRevisionId,
                'updated_at' => $ts,
            ]);
    }

    public function updateMainBranchLock(string $profileId, bool $locked, string $ts): void
    {
        // @phpstan-ignore-next-line sanctioned branch projection store write boundary.
        DB::table(self::TABLE)
            ->where('profile_id', $profileId)
            ->where('name', 'main')
            ->update([
                'is_locked' => $locked,
                'updated_at' => $ts,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeRow(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'profile_id' => (string) $row->profile_id,
            'name' => (string) $row->name,
            'head_revision_id' => is_scalar($row->head_revision_id) ? (string) $row->head_revision_id : null,
            'created_from_revision_id' => is_scalar($row->created_from_revision_id) ? (string) $row->created_from_revision_id : null,
            'is_main' => (bool) $row->is_main,
            'is_locked' => (bool) $row->is_locked,
            'direct_write_policy' => ProfileBranchDirectWritePolicy::normalizeForRead($row->direct_write_policy ?? null),
            'created_by' => $this->decodeJsonObject($row->created_by ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonObject(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        try {
            $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function assertSupportsNonMainBranchUpsertDriver(string $driver): void
    {
        if (in_array($driver, self::SUPPORTED_NON_MAIN_UPSERT_DRIVERS, true)) {
            return;
        }

        throw new \LogicException(sprintf(
            'DbProfileBranchProjectionStore::upsertNonMainBranch() supports only [%s]; driver "%s" is not supported.',
            implode(', ', self::SUPPORTED_NON_MAIN_UPSERT_DRIVERS),
            $driver,
        ));
    }
}
