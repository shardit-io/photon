<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branch-scoped page drafts (A1/P3).
 *
 * The event-sourced Document aggregate keeps a SINGLE draft per aggregate
 * (DocumentView.draft_payload), which is correct for the default workspace
 * where there is one live editing scope. The profile workspace edits the same
 * page on N branches at once, so a single column cannot hold the divergent
 * working copies — this table stores one draft row per (document, branch scope).
 *
 * It is profile-workspace draft WORKING STATE, the multi-branch evolution of
 * the direct-write profile document path sanctioned by ADR-0014 #10. The
 * durable, audited transition (publish) still drives the ES Document aggregate;
 * only the in-flight per-branch draft body lives here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_document_branch_drafts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // The ES Document aggregate this draft belongs to.
            $table->uuid('document_id');
            // Branch scope key — DocumentBranchDraftStore::scopeId(profileId, branch).
            // Single editing scope (default workspace) never writes this table.
            $table->string('scope_id');
            // Denormalised for branch-wide listing/merge (the scope_id encodes both).
            $table->uuid('profile_id')->nullable();
            $table->string('branch_name')->nullable();
            $table->json('draft_payload')->nullable();
            // The Document aggregate head version this draft was opened against —
            // echoed as expected_aggregate_version when the branch draft publishes.
            $table->unsignedBigInteger('draft_aggregate_version')->nullable();
            $table->uuid('draft_base_event_id')->nullable();
            $table->timestamp('draft_stale_since', 6)->nullable();
            $table->json('draft_body_descriptor')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->unique(['document_id', 'scope_id'], 'photon_document_branch_drafts_doc_scope_uq');
            $table->index(['profile_id', 'branch_name'], 'photon_document_branch_drafts_branch_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_document_branch_drafts');
    }
};
