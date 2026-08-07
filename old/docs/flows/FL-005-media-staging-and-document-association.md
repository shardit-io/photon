# FL-005: Media Staging & Document Association

**Serves:** [[UC-005]]  
**Constrained by:** [[D-005]]

## Summary
Execution flow handling temporary media upload requests, file storage placement, and document publication asset finalization.

## Files Touched
- [demo/laravel/routes/api.php](file:///home/user/ws/apps/photon/old/demo/laravel/routes/api.php)
- [pkg/php/infra/spatie-medialibrary-temporary-uploads/src/Http/Controllers/StoreTemporaryUploadController.php](file:///home/user/ws/apps/photon/old/pkg/php/infra/spatie-medialibrary-temporary-uploads/src/Http/Controllers/StoreTemporaryUploadController.php)

## Execution Steps
1. Editor selects file in media upload UI; client posts file metadata to `/api/photon/v1/storage/staged-uploads`.
2. `StoreTemporaryUploadController` validates file mime type and size budget.
3. Saves file into temporary blob storage directory (`/temp/uploads/...`) and returns temporary descriptor token.
4. Client attaches descriptor token to block data in document draft payload.
5. On document publish, media handler finalizes file path, moves blob to permanent storage, and binds permanent asset record.
