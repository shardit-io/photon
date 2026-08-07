# D-005: Two-Phase Staged Media Uploads

**Status:** Accepted (ADR-0006 baseline)  
**Constrains:** [[UC-005]], [[FL-005]]  
**Proven by:** `demo/laravel/tests/Feature/Media/StagedMediaUploadTest.php`

## Context
Directly attaching large media binary payloads to document save requests creates large HTTP payloads, high memory consumption, and transaction deadlock risks.

## Decision
1. **Two-Phase Upload Lifecycle**:
   - Phase 1: Client requests a temporary upload URL and uploads the binary asset directly to temporary blob storage (`/temp/uploads/...`).
   - Phase 2: Client passes the temporary media handle/descriptor in the document payload. When the document is saved or published, the media finalizer moves the asset from temporary storage into permanent media storage and binds its asset ID to the document.
2. **Orphan Cleanup**:
   - Unreferenced temporary uploads expire automatically after 24 hours.

## Consequences
- Keeps document save payloads small and fast.
- Eliminates transaction deadlocks during file processing.
