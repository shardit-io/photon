<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Init\Photon\Http\Support\PhotonPageReadYourWritesTargetResolver;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Events\DocumentBodyLinked;
use Init\Photon\Pages\Events\DocumentBodyRebound;
use Init\Photon\Pages\Events\DocumentCreated;
use Init\Photon\Pages\Events\DocumentMetadataUpdated;
use Init\Photon\Pages\Projectors\DocumentProjector;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::create('photon_page_read_your_writes_tokens', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('surface');
            $table->uuid('target_aggregate_id');
            $table->string('route')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->index(['surface', 'target_aggregate_id'], 'photon_page_ryw_tokens_surface_target_idx');
        });

        $this->ensureBackfillIndex();
        $this->backfillHistoricalTokens();
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_page_read_your_writes_tokens');
        $this->dropBackfillIndex();
    }

    private function backfillHistoricalTokens(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->backfillHistoricalTokensUsingSetBasedSql();
    }

    private function backfillHistoricalTokensUsingSetBasedSql(): void
    {
        $documentReadSurface = PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE;
        $documentBodyReadSurface = PhotonPageReadYourWritesTargetResolver::DOCUMENT_BODY_READ_SURFACE;

        DB::statement(<<<'SQL'
            CREATE TEMPORARY TABLE temp_photon_page_ryw_relevant_events AS
            SELECT
                outbox.event_id,
                outbox.append_order,
                outbox.aggregate_id::uuid AS aggregate_id,
                outbox.event_type,
                events.payload
            FROM event_outbox AS outbox
            INNER JOIN photon_events AS events
                ON events.append_order = outbox.append_order
            WHERE outbox.projector = ?
              AND outbox.event_type IN (?, ?, ?, ?, ?)
            SQL, [
            DocumentProjector::class,
            DocumentCreated::class,
            DocumentMetadataUpdated::class,
            DocumentBodyLinked::class,
            DocumentBodyRebound::class,
            DocumentBodyApplied::class,
        ]);

        try {
            DB::statement(<<<'SQL'
                CREATE TEMPORARY TABLE temp_photon_page_ryw_document_routes AS
                SELECT
                    event_id,
                    append_order,
                    aggregate_id AS document_aggregate_id,
                    CASE
                        WHEN BTRIM(COALESCE(payload->'documentPayload'->>'route', '')) = ''
                            OR BTRIM(payload->'documentPayload'->>'route') = '/'
                            THEN '/'
                        ELSE COALESCE(
                            NULLIF(
                                REGEXP_REPLACE(
                                    '/' || LTRIM(BTRIM(payload->'documentPayload'->>'route'), '/'),
                                    '/+$',
                                    ''
                                ),
                                ''
                            ),
                            '/'
                        )
                    END AS route
                FROM temp_photon_page_ryw_relevant_events
                WHERE event_type IN (?, ?)
                  AND BTRIM(COALESCE(payload->'documentPayload'->>'route', '')) <> ''
                SQL, [
                DocumentCreated::class,
                DocumentMetadataUpdated::class,
            ]);
            DB::statement(
                'CREATE INDEX temp_photon_page_ryw_document_routes_doc_append_idx '.
                'ON temp_photon_page_ryw_document_routes (document_aggregate_id, append_order DESC)'
            );

            DB::statement(<<<'SQL'
                CREATE TEMPORARY TABLE temp_photon_page_ryw_body_owners AS
                SELECT
                    event_id,
                    append_order,
                    aggregate_id AS document_aggregate_id,
                    CAST(NULLIF(BTRIM(payload->>'bodyAggregateId'), '') AS uuid) AS body_aggregate_id
                FROM temp_photon_page_ryw_relevant_events
                WHERE event_type IN (?, ?)
                  AND NULLIF(BTRIM(payload->>'bodyAggregateId'), '') IS NOT NULL
                SQL, [
                DocumentBodyLinked::class,
                DocumentBodyRebound::class,
            ]);
            DB::statement(
                'CREATE INDEX temp_photon_page_ryw_body_owners_body_append_idx '.
                'ON temp_photon_page_ryw_body_owners (body_aggregate_id, append_order DESC)'
            );

            DB::statement(<<<'SQL'
                INSERT INTO photon_page_read_your_writes_tokens (
                    event_id,
                    surface,
                    target_aggregate_id,
                    route,
                    created_at,
                    updated_at
                )
                SELECT
                    event_id,
                    ?,
                    document_aggregate_id,
                    route,
                    NOW(),
                    NOW()
                FROM temp_photon_page_ryw_document_routes
                ON CONFLICT (event_id) DO UPDATE
                SET surface = EXCLUDED.surface,
                    target_aggregate_id = EXCLUDED.target_aggregate_id,
                    route = EXCLUDED.route,
                    updated_at = EXCLUDED.updated_at
                SQL, [$documentReadSurface]);

            DB::statement(<<<'SQL'
                INSERT INTO photon_page_read_your_writes_tokens (
                    event_id,
                    surface,
                    target_aggregate_id,
                    route,
                    created_at,
                    updated_at
                )
                SELECT
                    owners.event_id,
                    ?,
                    owners.document_aggregate_id,
                    routes.route,
                    NOW(),
                    NOW()
                FROM temp_photon_page_ryw_body_owners AS owners
                INNER JOIN LATERAL (
                    SELECT route
                    FROM temp_photon_page_ryw_document_routes AS routes
                    WHERE routes.document_aggregate_id = owners.document_aggregate_id
                      AND routes.append_order <= owners.append_order
                    ORDER BY routes.append_order DESC
                    LIMIT 1
                ) AS routes ON true
                ON CONFLICT (event_id) DO UPDATE
                SET surface = EXCLUDED.surface,
                    target_aggregate_id = EXCLUDED.target_aggregate_id,
                    route = EXCLUDED.route,
                    updated_at = EXCLUDED.updated_at
                SQL, [$documentReadSurface]);

            DB::statement(<<<'SQL'
                INSERT INTO photon_page_read_your_writes_tokens (
                    event_id,
                    surface,
                    target_aggregate_id,
                    route,
                    created_at,
                    updated_at
                )
                SELECT
                    applied.event_id,
                    ?,
                    applied.aggregate_id,
                    routes.route,
                    NOW(),
                    NOW()
                FROM temp_photon_page_ryw_relevant_events AS applied
                INNER JOIN LATERAL (
                    SELECT document_aggregate_id
                    FROM temp_photon_page_ryw_body_owners AS owners
                    WHERE owners.body_aggregate_id = applied.aggregate_id
                      AND owners.append_order <= applied.append_order
                    ORDER BY owners.append_order DESC
                    LIMIT 1
                ) AS owner ON true
                INNER JOIN LATERAL (
                    SELECT route
                    FROM temp_photon_page_ryw_document_routes AS routes
                    WHERE routes.document_aggregate_id = owner.document_aggregate_id
                      AND routes.append_order <= applied.append_order
                    ORDER BY routes.append_order DESC
                    LIMIT 1
                ) AS routes ON true
                WHERE applied.event_type = ?
                ON CONFLICT (event_id) DO UPDATE
                SET surface = EXCLUDED.surface,
                    target_aggregate_id = EXCLUDED.target_aggregate_id,
                    route = EXCLUDED.route,
                    updated_at = EXCLUDED.updated_at
                SQL, [
                $documentBodyReadSurface,
                DocumentBodyApplied::class,
            ]);
        } finally {
            DB::statement('DROP TABLE IF EXISTS temp_photon_page_ryw_body_owners');
            DB::statement('DROP TABLE IF EXISTS temp_photon_page_ryw_document_routes');
            DB::statement('DROP TABLE IF EXISTS temp_photon_page_ryw_relevant_events');
        }
    }

    private function ensureBackfillIndex(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            if (DB::transactionLevel() > 0) {
                DB::statement(
                    'CREATE INDEX IF NOT EXISTS event_outbox_projector_append_order_idx '.
                    'ON event_outbox (projector, append_order)'
                );
            } else {
                DB::statement(
                    'CREATE INDEX CONCURRENTLY IF NOT EXISTS event_outbox_projector_append_order_idx '.
                    'ON event_outbox (projector, append_order)'
                );
            }

            return;
        }

        Schema::table('event_outbox', function (Blueprint $table): void {
            $table->index(['projector', 'append_order'], 'event_outbox_projector_append_order_idx');
        });
    }

    private function dropBackfillIndex(): void
    {
        if (! Schema::hasTable('event_outbox')) {
            return;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            if (DB::transactionLevel() > 0) {
                DB::statement('DROP INDEX IF EXISTS event_outbox_projector_append_order_idx');
            } else {
                DB::statement('DROP INDEX CONCURRENTLY IF EXISTS event_outbox_projector_append_order_idx');
            }

            return;
        }

        Schema::table('event_outbox', function (Blueprint $table): void {
            $table->dropIndex('event_outbox_projector_append_order_idx');
        });
    }
};
