<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_catalog_items', function (Blueprint $table): void {
            $table->json('current_payload')->nullable()->after('description');
            $table->json('draft_payload')->nullable()->after('current_payload');
            $table->json('release_payload')->nullable()->after('draft_payload');
            $table->unsignedBigInteger('current_aggregate_version')->default(0)->after('release_payload');
            $table->unsignedBigInteger('draft_aggregate_version')->nullable()->after('current_aggregate_version');
            $table->unsignedBigInteger('release_aggregate_version')->nullable()->after('draft_aggregate_version');
            $table->uuid('draft_base_event_id')->nullable()->after('release_aggregate_version');
            $table->timestamp('draft_stale_since')->nullable()->after('draft_base_event_id');
            $table->unsignedInteger('schema_version')->default(1)->after('draft_stale_since');
        });
    }

    public function down(): void
    {
        Schema::table('commerce_catalog_items', function (Blueprint $table): void {
            $table->dropColumn([
                'current_payload',
                'draft_payload',
                'release_payload',
                'current_aggregate_version',
                'draft_aggregate_version',
                'release_aggregate_version',
                'draft_base_event_id',
                'draft_stale_since',
                'schema_version',
            ]);
        });
    }
};
