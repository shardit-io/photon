<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branch page PUBLISHED body descriptor (A1/P4-profile Slice 3).
 *
 * Slice 3 captures a profile-branch page's BODY (blocks) per branch. The branch
 * row already has `draft_body_descriptor` (scaffolded in the create migration);
 * this adds the PUBLISHED counterpart so a branch publish can promote the draft
 * body descriptor to the published one — exactly mirroring published_payload for
 * the metadata (Slice 2).
 *
 * Each descriptor is `{body_aggregate_id}` pointing at a PER-BRANCH `DocumentBody`
 * aggregate (no `reference_id` — unlike the default DocumentView descriptor — since
 * a branch body is resolved DIRECTLY by `body_aggregate_id`, never by rebinding a
 * Reference). Critically it is NOT the shadow Document's shared `body_ref`, so a
 * branch edit never leaks onto the live serve or other branches. Dormant ES
 * bookkeeping until the per-branch serve switch reads it (flag `es_draft_body`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photon_document_branch_drafts', function (Blueprint $table): void {
            $table->json('published_body_descriptor')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('photon_document_branch_drafts', function (Blueprint $table): void {
            $table->dropColumn('published_body_descriptor');
        });
    }
};
