<?php

namespace Init\Locations\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Locations\Contracts\CountryLocationProfile;
use Init\Locations\Models\Location;
use Init\Locations\Models\LocationCountry;
use RuntimeException;

class NormalizeCountryLocationsAction
{
    public function execute(LocationCountry $country, CountryLocationProfile $profile): void
    {
        DB::table('locations')
            ->where('country_id', $country->getKey())
            ->where('source', 'osm')
            ->delete();

        foreach ($profile->normalizationRules() as $rule) {
            $this->insertRule($country, $rule);
        }

        $this->assignCanonicalSlugs($country);
    }

    /**
     * @param array{
     *     name:string,
     *     type:string,
     *     source:string,
     *     where:string,
     *     name_tags?:list<string>,
     *     native_name_tags?:list<string>,
     *     allowed_name_tags?:list<string>,
     *     skip_if_name_exists_for_types?:list<string>,
     *     searchable?:bool,
     *     require_allowed_name_script?:bool
     * } $rule
     */
    private function insertRule(LocationCountry $country, array $rule): void
    {
        $schema = (string) config('locations.raw_schema', 'locations_raw');
        $prefix = strtolower($country->code);
        $table = $this->resolveRawTable($schema, $prefix, $rule['source']);

        if ($table === null) {
            throw new RuntimeException(sprintf(
                'Raw import table not found in schema "%s". Expected one of: %s.',
                $schema,
                implode(', ', $this->rawTableCandidates($prefix, $rule['source'])),
            ));
        }

        $quotedTable = $this->quoteIdentifier($schema) . '.' . $this->quoteIdentifier($table);
        $rawAlias = 'raw_locations';
        $sourceRelation = $this->sourceRelation($quotedTable, $rule['source'], $rawAlias);
        $nameExpr = $this->localizedNameExpression($rule['name_tags'] ?? [], $rawAlias);
        $nativeExpr = $this->localizedNameExpression($rule['native_name_tags'] ?? [], $rawAlias);
        $allowedNameExpr = $this->localizedNameExpression($rule['allowed_name_tags'] ?? [], $rawAlias);
        $centerExpr = $rule['source'] === 'polygon'
            ? sprintf('ST_PointOnSurface(%s.way)', $rawAlias)
            : sprintf('%s.way', $rawAlias);
        $geomExpr = $rule['source'] === 'polygon'
            ? sprintf('ST_Multi(%s.way)::geometry(MultiPolygon, 4326)', $rawAlias)
            : 'NULL::geometry(MultiPolygon, 4326)';
        $osmTypeExpr = $rule['source'] === 'point'
            ? "'node'"
            : sprintf("CASE WHEN %s.osm_id < 0 THEN 'relation' ELSE 'way' END", $rawAlias);
        $searchable = ! array_key_exists('searchable', $rule) || (bool) $rule['searchable'] ? 'TRUE' : 'FALSE';
        $visibilityExpr = $this->visibilityExpression(
            allowedNameExpr: $allowedNameExpr,
            nameExpr: $nameExpr,
            nativeExpr: $nativeExpr,
            requireAllowedNameScript: (bool) ($rule['require_allowed_name_script'] ?? false),
        );
        $skipIfNameExistsExpr = $this->skipIfNameExistsExpression(
            country: $country,
            rule: $rule,
            nameExpr: $nameExpr,
        );
        $typeLiteral = $this->quoteLiteral($rule['type']);
        $ruleLiteral = $this->quoteLiteral($rule['name']);
        $sourceLiteral = $this->quoteLiteral($rule['source']);
        $whereExpr = $rule['where'];

        if ($skipIfNameExistsExpr !== null) {
            $whereExpr = sprintf('(%s) AND (%s)', $whereExpr, $skipIfNameExistsExpr);
        }

        $sql = <<<SQL
            INSERT INTO locations (
                id,
                country_id,
                parent_id,
                type,
                source,
                name,
                native_name,
                slug,
                osm_type,
                osm_id,
                admin_level,
                place_type,
                is_searchable,
                is_active,
                center_lat,
                center_lng,
                center,
                geom,
                meta,
                created_at,
                updated_at
            )
            SELECT
                gen_random_uuid(),
                ?::uuid,
                NULL,
                {$typeLiteral},
                'osm',
                {$nameExpr},
                NULLIF({$nativeExpr}, ''),
                lower(regexp_replace(trim(coalesce({$nameExpr}, {$nativeExpr}, {$typeLiteral})), '\\s+', '-', 'g')) || '-' || abs(osm_id)::text,
                {$osmTypeExpr},
                abs(osm_id),
                NULLIF(admin_level, '')::smallint,
                NULLIF(place, ''),
                ({$searchable}) AND ({$visibilityExpr}),
                {$visibilityExpr},
                ST_Y({$centerExpr}),
                ST_X({$centerExpr}),
                {$centerExpr},
                {$geomExpr},
                jsonb_strip_nulls(jsonb_build_object(
                    'source', 'osm',
                    'rule', {$ruleLiteral},
                    'raw_source', {$sourceLiteral},
                    'raw_schema', ?::text,
                    'raw_table', ?::text,
                    'country_code', ?::text,
                    'has_boundary', CASE WHEN {$geomExpr} IS NULL THEN FALSE ELSE TRUE END
                )),
                NOW(),
                NOW()
            FROM {$sourceRelation}
            WHERE {$whereExpr}
            ON CONFLICT (country_id, slug) DO NOTHING
        SQL;

        $bindings = [
            $country->getKey(),
            $schema,
            $table,
            strtoupper($country->code),
        ];

        if ($skipIfNameExistsExpr !== null) {
            $bindings[] = $country->getKey();
        }

        DB::statement($sql, $bindings);
    }

    private function resolveRawTable(string $schema, string $prefix, string $source): ?string
    {
        foreach ($this->rawTableCandidates($prefix, $source) as $table) {
            if ($this->tableExists($schema, $table)) {
                return $table;
            }
        }

        return null;
    }

    /**
     * @param list<string> $preferredTags
     */
    private function localizedNameExpression(array $preferredTags, ?string $alias = null): string
    {
        $parts = [];
        $tagsColumn = $this->qualifyColumn('tags', $alias);
        $nameColumn = $this->qualifyColumn('name', $alias);

        foreach ($preferredTags as $tag) {
            $parts[] = sprintf("NULLIF(%s->%s, '')", $tagsColumn, $this->quoteLiteral($tag));
        }

        $parts[] = sprintf('NULLIF(%s, \'\')', $nameColumn);

        return 'COALESCE(' . implode(', ', $parts) . ')';
    }

    private function sourceRelation(string $quotedTable, string $source, string $alias): string
    {
        if ($source !== 'polygon') {
            return sprintf('%s AS %s', $quotedTable, $alias);
        }

        $osmTypeExpr = "CASE WHEN osm_id < 0 THEN 'relation' ELSE 'way' END";

        return <<<SQL
            (
                SELECT DISTINCT ON ({$osmTypeExpr}, abs(osm_id))
                    *
                FROM {$quotedTable}
                ORDER BY
                    {$osmTypeExpr},
                    abs(osm_id),
                    ST_Area(way::geography) DESC NULLS LAST,
                    osm_id ASC
            ) AS {$alias}
        SQL;
    }

    private function tableExists(string $schema, string $table): bool
    {
        $result = DB::selectOne('SELECT to_regclass(?) AS table_name', [$schema . '.' . $table]);

        return filled($result?->table_name ?? null);
    }

    private function quoteIdentifier(string $value): string
    {
        return '"' . str_replace('"', '""', $value) . '"';
    }

    private function qualifyColumn(string $column, ?string $alias = null): string
    {
        if ($alias === null || $alias === '') {
            return $column;
        }

        return $alias . '.' . $column;
    }

    private function quoteLiteral(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    private function visibilityExpression(
        string $allowedNameExpr,
        string $nameExpr,
        string $nativeExpr,
        bool $requireAllowedNameScript,
    ): string {
        if (! $requireAllowedNameScript) {
            return 'TRUE';
        }

        $pattern = $this->quoteLiteral("^[A-Za-zА-Яа-яЁёӘәҒғҚқҢңӨөҰұҮүҺһІі0-9\\s\\-_'\"().,№/]+$");
        $candidateExpr = "COALESCE({$allowedNameExpr}, {$nameExpr}, {$nativeExpr}, '')";

        return "({$candidateExpr} <> '' AND {$candidateExpr} ~ {$pattern})";
    }

    /**
     * @param array{
     *     skip_if_name_exists_for_types?:list<string>
     * } $rule
     */
    private function skipIfNameExistsExpression(LocationCountry $country, array $rule, string $nameExpr): ?string
    {
        $types = array_values(array_filter($rule['skip_if_name_exists_for_types'] ?? [], static fn (mixed $value): bool => is_string($value) && $value !== ''));

        if ($types === []) {
            return null;
        }

        $typeList = implode(', ', array_map([$this, 'quoteLiteral'], $types));

        return <<<SQL
            NOT EXISTS (
                SELECT 1
                FROM locations AS existing
                WHERE existing.country_id = ?::uuid
                  AND existing.source = 'osm'
                  AND existing.type IN ({$typeList})
                  AND lower(existing.name) = lower({$nameExpr})
            )
        SQL;
    }

    /**
     * @return list<string>
     */
    private function rawTableCandidates(string $prefix, string $source): array
    {
        return [
            $prefix . '_' . $source,
            $prefix . '__' . $source,
        ];
    }

    private function assignCanonicalSlugs(LocationCountry $country): void
    {
        $usedSlugs = array_fill_keys(
            DB::table('locations')
                ->whereNotNull('canonical_slug')
                ->where('country_id', '!=', $country->getKey())
                ->pluck('canonical_slug')
                ->filter(fn (mixed $slug): bool => is_string($slug) && $slug !== '')
                ->all(),
            true,
        );

        Location::query()
            ->where('country_id', $country->getKey())
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->each(function (Location $location) use (&$usedSlugs): void {
                $baseSlug = Str::slug((string) $location->name);

                if ($baseSlug === '') {
                    $location->forceFill([
                        'canonical_slug' => null,
                    ])->save();

                    return;
                }

                $canonicalSlug = $baseSlug;
                $suffix = 2;

                while (isset($usedSlugs[$canonicalSlug])) {
                    $canonicalSlug = sprintf('%s-%d', $baseSlug, $suffix);
                    $suffix++;
                }

                $usedSlugs[$canonicalSlug] = true;

                $location->forceFill([
                    'canonical_slug' => $canonicalSlug,
                ])->save();
            });
    }
}
