# D-003: Compile-on-Publish Immutable Delivery Artifacts

**Status:** Accepted  
**Constrains:** [[UC-002]], [[FL-003]]

## Context
On-the-fly JSON document rendering for public delivery creates CPU overhead and database read contention during high traffic spikes.

## Decision
1. **Compile-on-Publish Pipeline**:
   - Publishing a release triggers an inline compilation step.
   - Compiles block trees, layout parameters, asset references, and design system variables into an immutable delivery artifact.
2. **Atomic Release Pointer Swap**:
   - The delivery subsystem serves published content directly from frozen delivery artifacts.
   - Publishing swaps the current site release pointer atomically.

## Consequences
- High-speed zero-computation public page delivery (`/api/photon/v1/delivery/pages/resolve`).
- Total decoupling of public read traffic from database editing workloads.
