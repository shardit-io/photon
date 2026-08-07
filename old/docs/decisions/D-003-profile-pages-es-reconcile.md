# D-003: Profile Pages ES Reconcile & Page History

**Status:** Accepted (Supersedes ADR-0014 #10)  
**Constrains:** [[UC-004]], [[FL-003]]  
**Proven by:** `demo/laravel/tests/Feature/Document/ProfileShadowDocumentTest.php`

## Context
Previously, profile workspace pages were stored solely as whole-tree JSON snapshots (`WorkspaceCommitted` -> `ProfileView.latest_tree`) without individual per-page draft/publish/restore capabilities.

## Decision
1. **Per-Page Event Sourced Aggregate**:
   - Elevate individual workspace pages to true event-sourced `Document` aggregates with linear history.
2. **Flag-Gated Rollout**:
   - Gated behind `photon.es_profile_pages` and `photon.profile_writable`.
   - Shadow document synchronization creates namespaced derived identities (`profile:{profileId}:{pageKey}`) to mirror metadata safely without breaking legacy snapshot saves.
3. **Branch Draft Isolation**:
   - Branch draft saves write per-branch rows in `photon_document_branch_drafts` and never contaminate live document projections until explicitly published.

## Consequences
- Unlocks Document Bar, Save Draft, Discard, and Version Compare UI per page.
- Preserves whole-tree snapshot as a fallback recovery safety net.
