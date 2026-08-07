# UC-005: Media Object Storage and Presigning

**Primary Actor:** Client Application / Content Editor  
**Constrained by:** [[D-001]]  
**Serviced by:** [[FL-002]]

## Description
Client applications request temporary presigned upload or download URLs to interact directly with object storage (MinIO / S3) without routing binary data streams through the main API controllers.

## Preconditions
- Client possesses valid tenant session credentials.

## Main Success Scenario
1. Client requests a presigned URL for media upload or asset retrieval.
2. The media service validates client authorization and tenant bucket context.
3. Generates a time-bounded presigned URL (via [[FL-002]]).
4. Client uploads or fetches binary content directly from object storage.

## What Must Hold
- Presigned URLs MUST expire after their configured TTL.
- Media object storage paths MUST enforce tenant bucket isolation.
