<?php

namespace Init\Locations\Actions;

use Illuminate\Support\Facades\DB;
use Init\Locations\Contracts\CountryLocationProfile;
use Init\Locations\Models\LocationCountry;

class RebuildLocationHierarchyAction
{
    public function execute(LocationCountry $country, CountryLocationProfile $profile): void
    {
        foreach ($profile->parentResolutionMap() as $childType => $parentTypes) {
            if ($parentTypes === []) {
                continue;
            }

            DB::table('locations')
                ->where('country_id', $country->getKey())
                ->where('type', $childType)
                ->update([
                    'parent_id' => null,
                    'updated_at' => now(),
                ]);

            $parentTypeList = implode(', ', array_map([$this, 'quoteLiteral'], $parentTypes));

            $sql = <<<SQL
                UPDATE locations AS child
                SET
                    parent_id = parent_choice.parent_id,
                    updated_at = NOW()
                FROM (
                    SELECT
                        candidate.id AS child_id,
                        (
                            SELECT parent.id
                            FROM locations AS parent
                            WHERE parent.country_id = candidate.country_id
                              AND parent.id <> candidate.id
                              AND parent.type IN ({$parentTypeList})
                              AND parent.geom IS NOT NULL
                              AND parent.geom && candidate.center
                              AND ST_Covers(parent.geom, candidate.center)
                            ORDER BY ST_Area(parent.geom::geography) ASC
                            LIMIT 1
                        ) AS parent_id
                    FROM locations AS candidate
                    WHERE candidate.country_id = ?::uuid
                      AND candidate.type = ?
                      AND candidate.center IS NOT NULL
                ) AS parent_choice
                WHERE child.id = parent_choice.child_id
                  AND parent_choice.parent_id IS NOT NULL
            SQL;

            DB::statement($sql, [
                $country->getKey(),
                $childType,
            ]);
        }
    }

    private function quoteLiteral(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }
}
