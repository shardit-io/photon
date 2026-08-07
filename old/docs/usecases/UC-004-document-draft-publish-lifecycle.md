# UC-004: Document Draft and Publish Lifecycle

**Primary Actor:** Authenticated Editor / Publisher  
**Constrained by:** [[D-001]], [[D-003]]  
**Serviced by:** [[FL-003]]

## Description
An editor saves working drafts of a document, discards unwanted draft iterations, and publishes confirmed revisions to make them live on the public site surface.

## Preconditions
- User has permission to edit and publish target documents.

## Main Success Scenario
1. Editor modifies document content or structural layout.
2. Studio triggers draft save to persist changes as a working draft (via [[FL-003]]).
3. The system creates or updates a branch draft without altering the published live view.
4. Editor clicks "Publish".
5. The system validates the draft payload, appends a publish event to the document event stream, promotes the draft payload to published state, and clears the draft buffer.

## What Must Hold
- Saving a draft MUST NOT affect the public live view seen by anonymous visitors until explicit publication.
- Publishing MUST advance aggregate version and update published payload atomically.
- Attempting to publish without an active draft MUST return a 409 Conflict.
