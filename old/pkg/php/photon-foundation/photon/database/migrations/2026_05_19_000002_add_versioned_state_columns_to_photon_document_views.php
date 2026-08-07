<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photon_document_views', function (Blueprint $table): void {
            $table->json('current_payload')->nullable()->after('document_payload');
            $table->json('draft_payload')->nullable()->after('current_payload');
            $table->unsignedBigInteger('draft_aggregate_version')->nullable()->after('aggregate_version');
            $table->uuid('draft_base_event_id')->nullable()->after('draft_aggregate_version');
            $table->timestamp('draft_stale_since', 6)->nullable()->after('draft_base_event_id');
            $table->json('release_payload')->nullable()->after('draft_payload');
            $table->unsignedBigInteger('release_aggregate_version')->nullable()->after('draft_aggregate_version');
            $table->string('status')->default('published')->after('release_aggregate_version');
            $table->json('current_body_descriptor')->nullable()->after('status');
            $table->json('draft_body_descriptor')->nullable()->after('current_body_descriptor');

            $table->index('status', 'photon_document_views_status_idx');
        });

        // Back-compat backfill: existing rows were published immediately, so the
        // already-projected document_payload is the live (current) payload.
        DB::table('photon_document_views')->update([
            'current_payload' => DB::raw('document_payload'),
            'status' => 'published',
        ]);
    }

    public function down(): void
    {
        Schema::table('photon_document_views', function (Blueprint $table): void {
            $table->dropIndex('photon_document_views_status_idx');
            $table->dropColumn([
                'current_payload',
                'draft_payload',
                'draft_aggregate_version',
                'draft_base_event_id',
                'draft_stale_since',
                'release_payload',
                'release_aggregate_version',
                'status',
                'current_body_descriptor',
                'draft_body_descriptor',
            ]);
        });
    }
};
