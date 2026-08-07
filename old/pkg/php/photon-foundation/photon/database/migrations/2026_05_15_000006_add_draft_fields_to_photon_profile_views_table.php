<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photon_profile_views', function (Blueprint $table): void {
            if (! Schema::hasColumn('photon_profile_views', 'draft_payload')) {
                $table->jsonb('draft_payload')->nullable()->after('latest_imported_at');
            }

            if (! Schema::hasColumn('photon_profile_views', 'draft_aggregate_version')) {
                $table->unsignedInteger('draft_aggregate_version')->nullable()->after('draft_payload');
            }

            if (! Schema::hasColumn('photon_profile_views', 'draft_base_event_id')) {
                $table->uuid('draft_base_event_id')->nullable()->after('draft_aggregate_version');
            }

            if (! Schema::hasColumn('photon_profile_views', 'draft_stale_since')) {
                $table->timestamp('draft_stale_since', 6)->nullable()->after('draft_base_event_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('photon_profile_views', function (Blueprint $table): void {
            foreach ([
                'draft_stale_since',
                'draft_base_event_id',
                'draft_aggregate_version',
                'draft_payload',
            ] as $column) {
                if (Schema::hasColumn('photon_profile_views', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
