# UC-002: Site Profile Release Publish

**Primary Actor:** Site Administrator / System Publisher  
**Constrained by:** [[D-003]]  
**Serviced by:** [[FL-003]]

## Description
An administrator publishes a site release. The system triggers compile-on-publish processing to build and freeze public delivery artifacts and updates the live release pointer.

## Preconditions
- Site profile exists with pending changes or draft state.
- User holds valid publishing authority.

## Main Success Scenario
1. Administrator executes the release publish command.
2. The command gateway validates actor permissions and tenant context.
3. The publish pipeline compiles page blocks into an immutable delivery artifact (via [[FL-003]]).
4. The system updates the site current-release pointer to reference the newly frozen release artifact.

## What Must Hold
- Release publication MUST generate immutable delivery artifacts.
- Atomic pointer swap MUST ensure zero-downtime transition for public visitors.
