# FL-004: Profile Workspace Snapshot & Shadow Sync

**Serves:** [[UC-004]]  
**Constrained by:** [[D-003]]

## Summary
Execution flow handling workspace tree commits, JSON snapshot persistence into `ProfileView.latest_tree`, and best-effort per-page `ProfileShadowDocument` metadata synchronization.

## Files Touched
- [pkg/php/photon-foundation/photon/src/Pages/Support/ProfileShadowDocument.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Support/ProfileShadowDocument.php)
- [pkg/php/photon-foundation/photon/src/Profile/Projectors/ProfileProjector.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Profile/Projectors/ProfileProjector.php)

## Execution Steps
1. User commits a profile-workspace layout update.
2. `ProfileProjector::applyWorkspaceCommitted()` writes the full-tree JSON snapshot into `ProfileView.latest_tree`.
3. If `photon.es_profile_pages` is enabled, `ProfileShadowDocument` computes derived UUIDv5 document IDs (`documentId = UUIDv5(profileId, pageKey)`).
4. Synchronizes shadow page metadata onto derived `Document` ES aggregate without altering the live tree snapshot.
5. Enables Document Bar and History panel in studio for workspace pages.
