# Flows Index (old — Laravel + Next.js Stack)

Execution flows for `old` mapping runtime processes to exact source code files and symbols.

## Available Flows

| Flow ID | Name | Summary |
|---|---|---|
| [[FL-001]] | [Laravel Manifest Generation & Resolve](file:///home/user/ws/apps/photon/old/docs/flows/FL-001-manifest-generation-and-resolve.md) | Backend document controllers, manifest resolution, DTO serialization |
| [[FL-002]] | [Next.js Studio Shell & Mode Switcher](file:///home/user/ws/apps/photon/old/docs/flows/FL-002-nextjs-runtime-and-studio-rendering.md) | Frontend studio runtime, component registry, preview/content/builder modes |
| [[FL-003]] | [Document Studio Draft Save & Publish](file:///home/user/ws/apps/photon/old/docs/flows/FL-003-document-studio-draft-save-and-publish.md) | Save draft, publish handler, branch draft store, event projector sync |
| [[FL-004]] | [Profile Workspace Snapshot & Shadow Sync](file:///home/user/ws/apps/photon/old/docs/flows/FL-004-profile-workspace-snapshot-and-shadow-sync.md) | Workspace committed event, profile tree snapshot, shadow document sync |
| [[FL-005]] | [Media Staging & Document Association](file:///home/user/ws/apps/photon/old/docs/flows/FL-005-media-staging-and-document-association.md) | Temp upload controller, storage driver, and document media finalization |

## Reverse Index: File Path -> Flows

This reverse lookup index maps source code files to the flows that touch them.

| File Path | Related Flows |
|---|---|
| [demo/laravel/routes/api.php](file:///home/user/ws/apps/photon/old/demo/laravel/routes/api.php) | [[FL-001]], [[FL-003]], [[FL-005]] |
| [pkg/php/photon-foundation/photon/src/Pages/Http/Studio/DocumentStudioController.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Http/Studio/DocumentStudioController.php) | [[FL-001]], [[FL-003]] |
| [pkg/php/photon-foundation/photon/src/Pages/Handlers/SaveDocumentDraftHandler.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Handlers/SaveDocumentDraftHandler.php) | [[FL-003]] |
| [pkg/php/photon-foundation/photon/src/Pages/Handlers/PublishDocumentHandler.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Handlers/PublishDocumentHandler.php) | [[FL-003]] |
| [pkg/php/photon-foundation/photon/src/Pages/Projectors/DocumentProjector.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Projectors/DocumentProjector.php) | [[FL-003]] |
| [pkg/php/photon-foundation/photon/src/Pages/Support/ProfileShadowDocument.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Support/ProfileShadowDocument.php) | [[FL-004]] |
| [pkg/php/photon-foundation/photon/src/Profile/Projectors/ProfileProjector.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Profile/Projectors/ProfileProjector.php) | [[FL-004]] |
| [pkg/php/infra/spatie-medialibrary-temporary-uploads/src/Http/Controllers/StoreTemporaryUploadController.php](file:///home/user/ws/apps/photon/old/pkg/php/infra/spatie-medialibrary-temporary-uploads/src/Http/Controllers/StoreTemporaryUploadController.php) | [[FL-005]] |
| [demo/nextjs/src/app/page.tsx](file:///home/user/ws/apps/photon/old/demo/nextjs/src/app/page.tsx) | [[FL-002]] |
| [pkg/npm/photon-foundation/photon/src/studio/studio-panel.tsx](file:///home/user/ws/apps/photon/old/pkg/npm/photon-foundation/photon/src/studio/studio-panel.tsx) | [[FL-002]], [[FL-003]] |
| [pkg/npm/photon-foundation/photon/src/studio/surfaces.tsx](file:///home/user/ws/apps/photon/old/pkg/npm/photon-foundation/photon/src/studio/surfaces.tsx) | [[FL-002]], [[FL-003]] |
