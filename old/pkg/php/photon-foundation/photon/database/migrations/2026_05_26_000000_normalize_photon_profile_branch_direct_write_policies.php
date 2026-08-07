<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Branches\ProfileBranchDirectWritePolicy;

return new class extends Migration
{
    public function up(): void
    {
        $this->normalizePoliciesInPlace();

        if (DB::connection()->getDriverName() === 'pgsql') {
            $this->migratePostgres();
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $this->rollbackPostgres();
        }
    }

    private function migratePostgres(): void
    {
        DB::statement(sprintf(
            "ALTER TABLE photon_profile_branches ALTER COLUMN direct_write_policy SET DEFAULT '%s'",
            ProfileBranchDirectWritePolicy::ALLOWED,
        ));
        DB::statement('ALTER TABLE photon_profile_branches DROP CONSTRAINT IF EXISTS photon_profile_branches_direct_write_policy_check');
        DB::statement(sprintf(<<<'SQL'
            ALTER TABLE photon_profile_branches
            ADD CONSTRAINT photon_profile_branches_direct_write_policy_check
            CHECK (direct_write_policy IN ('%s', '%s'))
        SQL, ProfileBranchDirectWritePolicy::ALLOWED, ProfileBranchDirectWritePolicy::FORBIDDEN));
    }

    private function rollbackPostgres(): void
    {
        DB::statement('ALTER TABLE photon_profile_branches DROP CONSTRAINT IF EXISTS photon_profile_branches_direct_write_policy_check');
        DB::statement("ALTER TABLE photon_profile_branches ALTER COLUMN direct_write_policy SET DEFAULT 'allow'");
    }

    private function normalizePoliciesInPlace(): void
    {
        $normalizedPolicySql = $this->normalizedPolicySql();

        // Roll forward in one set-based pass so large branch tables do not pay
        // N round trips or N row-targeted UPDATE statements during deploy.
        DB::statement(sprintf(
            'UPDATE photon_profile_branches SET direct_write_policy = %s WHERE %s',
            $normalizedPolicySql,
            $this->needsNormalizationWhereSql($normalizedPolicySql),
        ));
    }

    private function normalizedPolicySql(): string
    {
        $normalizedTokenSql = $this->normalizedTokenSql();

        return sprintf(
            "CASE %s
                WHEN 'allow' THEN '%s'
                WHEN '%s' THEN '%s'
                WHEN 'deny' THEN '%s'
                WHEN 'denied' THEN '%s'
                WHEN 'forbid' THEN '%s'
                WHEN '%s' THEN '%s'
                ELSE '%s'
            END",
            $normalizedTokenSql,
            ProfileBranchDirectWritePolicy::ALLOWED,
            ProfileBranchDirectWritePolicy::ALLOWED,
            ProfileBranchDirectWritePolicy::ALLOWED,
            ProfileBranchDirectWritePolicy::FORBIDDEN,
            ProfileBranchDirectWritePolicy::FORBIDDEN,
            ProfileBranchDirectWritePolicy::FORBIDDEN,
            ProfileBranchDirectWritePolicy::FORBIDDEN,
            ProfileBranchDirectWritePolicy::FORBIDDEN,
            ProfileBranchDirectWritePolicy::FORBIDDEN,
        );
    }

    private function normalizedTokenSql(): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlsrv' => "LOWER(LTRIM(RTRIM(COALESCE(direct_write_policy, ''))))",
            default => "LOWER(TRIM(COALESCE(direct_write_policy, '')))",
        };
    }

    private function needsNormalizationWhereSql(string $normalizedPolicySql): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => sprintf('direct_write_policy IS DISTINCT FROM %s', $normalizedPolicySql),
            'mysql' => sprintf(
                "CAST(COALESCE(direct_write_policy, '') AS BINARY) <> CAST(%s AS BINARY)",
                $normalizedPolicySql,
            ),
            'sqlsrv' => sprintf(
                "CONVERT(VARBINARY(MAX), COALESCE(direct_write_policy, '')) <> CONVERT(VARBINARY(MAX), %s)",
                $normalizedPolicySql,
            ),
            default => sprintf("COALESCE(direct_write_policy, '') <> %s", $normalizedPolicySql),
        };
    }
};
