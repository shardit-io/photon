<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branch page PUBLISHED surface (A1/P4-profile Slice 2).
 *
 * Slice 1 made a profile-branch page draftable: a scoped DocumentDraftSaved
 * lands a row here holding the branch's working DRAFT, while the live default
 * DocumentView stays untouched. Slice 2 adds the branch's PUBLISHED surface to
 * the SAME row, so the table now holds the branch's full page state: a working
 * draft and the last published payload, independent per (document, branch).
 *
 * A scoped publish promotes draft_payload -> published_payload (clearing the
 * draft); a scoped discard clears only the draft and keeps the published surface.
 * This is ES bookkeeping the per-branch serve switch (P3c) later reads from — the
 * branch is still served from the profile tree until then, so these columns are
 * additive and dormant (nothing serves them yet), exactly like the dormant page
 * references in P3c-write.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photon_document_branch_drafts', function (Blueprint $table): void {
            // The branch's published page payload (promoted from draft_payload on a
            // scoped publish). Null until the branch publishes its first draft.
            $table->json('published_payload')->nullable()->after('draft_body_descriptor');
            // The Document aggregate (live stream) version the publish rode on —
            // the pin a ref-aware serve can resolve the published body against.
            $table->unsignedBigInteger('published_aggregate_version')->nullable()->after('published_payload');
            // When the branch last published (audit; null until first publish).
            $table->timestamp('published_at', 6)->nullable()->after('published_aggregate_version');
        });
    }

    public function down(): void
    {
        Schema::table('photon_document_branch_drafts', function (Blueprint $table): void {
            $table->dropColumn(['published_payload', 'published_aggregate_version', 'published_at']);
        });
    }
};
