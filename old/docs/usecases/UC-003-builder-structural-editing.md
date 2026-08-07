# UC-003: Builder Structural Editing

**Primary Actor:** Authenticated Site Administrator  
**Constrained by:** [[D-002]]  
**Serviced by:** [[FL-002]]

## Description
An administrator enters builder mode to perform structural layout composition, adding new blocks from the block palette, reordering existing sections via drag-and-drop, and editing block properties in the property inspector.

## Preconditions
- User has active administrator permissions.
- Page manifest is loaded into the studio runtime.

## Main Success Scenario
1. Administrator switches to builder mode.
2. The site view compresses into a canvas with a left block palette and right property inspector (via [[FL-002]]).
3. Administrator drags a new block from the palette onto the canvas section target.
4. The canvas updates the manifest structure dynamically.
5. Administrator selects a block, opening its properties in the right inspector, and modifies layout props (padding, alignment, background).

## What Must Hold
- Drag-and-drop operations MUST restrict placement strictly to valid container targets.
- Invalid drop targets MUST revert cleanly without corrupting the document tree.
