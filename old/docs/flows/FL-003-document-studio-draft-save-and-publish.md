# FL-003: Document Studio Draft Save & Publish

**Serves:** [[UC-004]]  
**Constrained by:** [[D-003]]

## Summary
Execution flow handling draft persistence, branch isolation, event sourcing dispatch, and document publication.

## Files Touched
- [demo/laravel/routes/api.php](file:///home/user/ws/apps/photon/old/demo/laravel/routes/api.php)
- [pkg/php/photon-foundation/photon/src/Pages/Http/Studio/DocumentStudioController.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Http/Studio/DocumentStudioController.php)
- [pkg/php/photon-foundation/photon/src/Pages/Handlers/SaveDocumentDraftHandler.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Handlers/SaveDocumentDraftHandler.php)
- [pkg/php/photon-foundation/photon/src/Pages/Handlers/PublishDocumentHandler.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Handlers/PublishDocumentHandler.php)
- [pkg/php/photon-foundation/photon/src/Pages/Projectors/DocumentProjector.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Projectors/DocumentProjector.php)
- [pkg/npm/photon-foundation/photon/src/studio/studio-panel.tsx](file:///home/user/ws/apps/photon/old/pkg/npm/photon-foundation/photon/src/studio/studio-panel.tsx)
- [pkg/npm/photon-foundation/photon/src/studio/surfaces.tsx](file:///home/user/ws/apps/photon/old/pkg/npm/photon-foundation/photon/src/studio/surfaces.tsx)

## Execution Steps
1. User triggers Save Draft or Publish in `studio-panel.tsx` / `surfaces.tsx`.
2. HTTP POST reaches `DocumentStudioController::saveDraft` or `DocumentStudioController::publish` routed via `demo/laravel/routes/api.php`.
3. `SaveDocumentDraftHandler` dispatches `DocumentDraftSaved` domain event.
4. `DocumentProjector` intercepts the event:
   - For scoped branch saves, routes payload into `photon_document_branch_drafts`.
   - For canonical draft saves, updates `photon_documents` draft columns.
5. On publish, `PublishDocumentHandler` validates aggregate version, dispatches `DocumentPublished`, promotes draft payload to published state, and clears branch draft records.
