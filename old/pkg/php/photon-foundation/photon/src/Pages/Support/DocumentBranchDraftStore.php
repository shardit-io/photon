<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use Illuminate\Support\Collection;
use Init\Photon\Pages\Models\DocumentBranchDraft;

/**
 * Read facade + scope addressing for branch-scoped page drafts (A1/P3a).
 *
 * The default workspace edits a page in a single scope, so its draft lives in
 * DocumentView.draft_payload. The profile workspace edits the same page on many
 * branches concurrently; each branch's working copy is a row in the
 * photon_document_branch_drafts projection, keyed by the Document aggregate id
 * plus a stable branch scope. The scope string doubles as the optional `scopeId`
 * carried by the Document lifecycle events, so the projector can route a scoped
 * DocumentDraftSaved to the right branch row and a later publish can map a
 * branch draft back to the aggregate it promotes.
 *
 * Writes are owned by DocumentProjector (every projection is projector-written);
 * this class only reads and derives scope keys.
 */
final class DocumentBranchDraftStore
{
    /**
     * Stable scope key for a page draft on a profile branch. Encodes both the
     * profile and the branch so default-workspace single-scope drafts (which
     * never reach this projection) and branch drafts share one addressing model.
     */
    public static function scopeId(string $profileId, string $branchName): string
    {
        return 'branch:'.$profileId.':'.$branchName;
    }

    /**
     * Split a branch scope key back into its (profileId, branchName) parts.
     * Returns [null, null] for anything that is not a branch scope (e.g. the
     * default workspace's null scope), so callers can store the denormalised
     * columns without re-deriving them.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function parseScope(?string $scopeId): array
    {
        if ($scopeId === null) {
            return [null, null];
        }

        // limit 3 keeps any ':' inside the branch name intact.
        $parts = explode(':', $scopeId, 3);

        if (count($parts) !== 3 || $parts[0] !== 'branch') {
            return [null, null];
        }

        return [$parts[1], $parts[2]];
    }

    public function find(string $documentId, string $scopeId): ?DocumentBranchDraft
    {
        return DocumentBranchDraft::query()
            ->where('document_id', $documentId)
            ->where('scope_id', $scopeId)
            ->first();
    }

    public function exists(string $documentId, string $scopeId): bool
    {
        return DocumentBranchDraft::query()
            ->where('document_id', $documentId)
            ->where('scope_id', $scopeId)
            ->exists();
    }

    /**
     * Whether a branch has a WORKING draft (draft_payload present) — distinct from
     * exists(), which is true even for a published-only row (A1/P4-profile Slice 2:
     * a scoped publish promotes the draft to published_payload and clears the
     * draft, leaving the row in place). Drives metadataBaseline.hasServerDraft so
     * the Document Bar offers Discard/Publish only when there is a draft to act on.
     */
    public function hasDraft(string $documentId, string $scopeId): bool
    {
        return DocumentBranchDraft::query()
            ->where('document_id', $documentId)
            ->where('scope_id', $scopeId)
            ->whereNotNull('draft_payload')
            ->exists();
    }

    /**
     * @return Collection<int, DocumentBranchDraft>
     */
    public function forBranch(string $profileId, string $branchName): Collection
    {
        /** @var Collection<int, DocumentBranchDraft> $drafts */
        $drafts = DocumentBranchDraft::query()
            ->where('scope_id', self::scopeId($profileId, $branchName))
            ->orderBy('document_id')
            ->get();

        return $drafts;
    }

    /**
     * @return Collection<int, DocumentBranchDraft>
     */
    public function forDocument(string $documentId): Collection
    {
        /** @var Collection<int, DocumentBranchDraft> $drafts */
        $drafts = DocumentBranchDraft::query()
            ->where('document_id', $documentId)
            ->orderBy('scope_id')
            ->get();

        return $drafts;
    }
}
