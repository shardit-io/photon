# UC-002: Inline Content Editing

**Primary Actor:** Authenticated Editor / Admin  
**Constrained by:** [[D-002]]  
**Serviced by:** [[FL-002]]

## Description
An authenticated user switches the website surface into content editing mode to make direct text, image, and field updates directly on the live page layout.

## Preconditions
- User is authenticated with editor or administrator credentials.
- Target page is loaded in the browser runtime.

## Main Success Scenario
1. The authenticated editor toggles the editing mode switch to content mode.
2. Editable fields (headings, text blocks, call-to-action buttons, images) display visual editing outlines (via [[FL-002]]).
3. The editor clicks directly on an inline field and types updated content.
4. Changes are updated in the local draft state and staged for auto-save.

## What Must Hold
- Inline edits MUST NOT alter structural layout boundaries or block sequence order.
- Unsaved inline edits MUST be preserved across temporary browser refresh via local draft storage.
