# UC-001: Public Page Rendering

**Primary Actor:** Anonymous Website Visitor  
**Constrained by:** [[D-001]], [[D-002]]  
**Serviced by:** [[FL-001]], [[FL-002]]

## Description
An anonymous visitor opens a website URL. The system resolves the page manifest, constructs the component hierarchy, and presents a responsive, styled public page without administrative controls or editing overlays.

## Preconditions
- The target document or profile page exists and has a published revision.

## Main Success Scenario
1. The visitor navigates to a public path on the website.
2. The frontend runtime requests the current published document manifest from the backend host (via [[FL-001]]).
3. The backend host returns the JSON manifest document containing block data, layout attributes, and theme variables.
4. The frontend runtime resolves the manifest blocks against the registered block components and renders the page structure (via [[FL-002]]).
5. The visitor views the rendered landing page in preview mode.

## What Must Hold
- Anonymous requests MUST NOT expose administrative studio toolbars, edit buttons, or draft indicators.
- Page rendering MUST fall back to a 404 response if no published document or page path exists.
- The visual presentation MUST match configured theme tokens.
