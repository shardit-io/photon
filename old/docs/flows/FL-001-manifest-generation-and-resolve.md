# FL-001: Laravel Manifest Generation & Resolve

**Serves:** [[UC-001]]  
**Constrained by:** [[D-001]]

## Summary
Execution flow for resolving document manifests in Laravel and serving public JSON responses over HTTP.

## Files Touched
- [demo/laravel/routes/api.php](file:///home/user/ws/apps/photon/old/demo/laravel/routes/api.php)
- [pkg/php/photon-foundation/photon/src/Pages/Http/Studio/DocumentStudioController.php](file:///home/user/ws/apps/photon/old/pkg/php/photon-foundation/photon/src/Pages/Http/Studio/DocumentStudioController.php)

## Execution Steps
1. Request hits `/api/photon/v1/documents/{key}` routed via `demo/laravel/routes/api.php`.
2. `DocumentStudioController::resolve()` locates the document key or route identifier.
3. Queries document view and serializes block tree and layout options into document manifest JSON payload.
4. Returns HTTP 200 with document JSON or HTTP 404 if not found.
