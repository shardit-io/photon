<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('init/locations requires the pgsql driver.');
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
        DB::statement('CREATE EXTENSION IF NOT EXISTS hstore');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('location_countries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 2)->unique();
            $table->string('name');
            $table->string('native_name')->nullable();
            $table->string('flag')->nullable();
            $table->text('extract_url')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('country_id')->constrained('location_countries')->cascadeOnDelete();
            $table->uuid('parent_id')->nullable()->index();
            $table->string('type')->index();
            $table->string('source')->default('osm')->index();
            $table->string('name');
            $table->string('native_name')->nullable();
            $table->string('slug');
            $table->string('canonical_slug')->nullable();
            $table->string('osm_type')->nullable();
            $table->bigInteger('osm_id')->nullable();
            $table->unsignedSmallInteger('admin_level')->nullable();
            $table->string('place_type')->nullable();
            $table->boolean('is_searchable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['country_id', 'type']);
            $table->index(['country_id', 'parent_id']);
            $table->unique(['country_id', 'slug']);
            $table->unique('canonical_slug');
        });

        DB::statement('ALTER TABLE locations ADD COLUMN center geometry(Point, 4326)');
        DB::statement('ALTER TABLE locations ADD COLUMN geom geometry(MultiPolygon, 4326)');
        DB::statement('ALTER TABLE locations ADD CONSTRAINT locations_parent_fk FOREIGN KEY (parent_id) REFERENCES locations(id) ON DELETE SET NULL');
        DB::statement('CREATE INDEX locations_center_gix ON locations USING GIST(center)');
        DB::statement('CREATE INDEX locations_geom_gix ON locations USING GIST(geom)');
        DB::statement('CREATE UNIQUE INDEX locations_country_source_osm_uidx ON locations(country_id, source, osm_type, osm_id) WHERE osm_type IS NOT NULL AND osm_id IS NOT NULL');
        DB::statement(
            "CREATE INDEX locations_name_trgm_idx
            ON locations
            USING gin (name gin_trgm_ops)
            WHERE is_active = true AND is_searchable = true"
        );
        DB::statement(
            "CREATE INDEX locations_native_name_trgm_idx
            ON locations
            USING gin (native_name gin_trgm_ops)
            WHERE is_active = true AND is_searchable = true AND native_name IS NOT NULL"
        );
        DB::statement(
            "CREATE INDEX locations_slug_trgm_idx
            ON locations
            USING gin (slug gin_trgm_ops)
            WHERE is_active = true AND is_searchable = true"
        );
        DB::statement(
            "CREATE INDEX locations_search_scope_idx
            ON locations (type, admin_level, name)
            WHERE is_active = true AND is_searchable = true"
        );

        Schema::create('location_import_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('country_code', 2)->index();
            $table->text('source_url')->nullable();
            $table->text('extract_path')->nullable();
            $table->string('raw_schema')->nullable();
            $table->string('raw_prefix')->nullable();
            $table->string('status')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS locations_country_source_osm_uidx');
        DB::statement('DROP INDEX IF EXISTS locations_name_trgm_idx');
        DB::statement('DROP INDEX IF EXISTS locations_native_name_trgm_idx');
        DB::statement('DROP INDEX IF EXISTS locations_slug_trgm_idx');
        DB::statement('DROP INDEX IF EXISTS locations_search_scope_idx');
        DB::statement('DROP INDEX IF EXISTS locations_geom_gix');
        DB::statement('DROP INDEX IF EXISTS locations_center_gix');
        DB::statement('ALTER TABLE locations DROP CONSTRAINT IF EXISTS locations_parent_fk');

        Schema::dropIfExists('location_import_runs');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('location_countries');
    }
};
