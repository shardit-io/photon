# UC-005: Staged Media Upload and Finalization

**Primary Actor:** Authenticated Editor  
**Constrained by:** [[D-005]]  
**Serviced by:** [[FL-005]]

## Description
An editor uploads a media binary asset (image or document) to temporary storage, previews the asset within the editor canvas, and attaches the asset permanently upon document save/publish.

## Preconditions
- User is authenticated with editing privileges.

## Main Success Scenario
1. Editor selects an image upload control in the block editor.
2. The client requests a temporary upload target from the backend (via [[FL-005]]).
3. The binary file is stored in temporary media storage, returning a temporary asset descriptor.
4. The client previews the image using the temporary descriptor.
5. Editor saves or publishes the page document.
6. The backend finalizes the temporary asset into permanent media storage and links the permanent asset ID to the document.

## What Must Hold
- Temporary uploads MUST NOT mutate published page media until document save/publish finalization.
- Failed or abandoned temporary uploads MUST be purged after expiration without leaving orphaned records.
