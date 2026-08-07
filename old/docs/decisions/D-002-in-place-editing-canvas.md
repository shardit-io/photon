# D-002: In-Place Editing Canvas & Product Surfaces

**Status:** Accepted  
**Constrains:** [[UC-002]], [[UC-003]], [[FL-002]]  
**Proven by:** `tests/nextjs/contracts/editing-modes.test.ts`

## Context
Traditional CMS architectures maintain three disconnected rendering trees: the public backend, the public frontend view, and a separate administrative site builder. This leads to code duplication, visual mismatch, and fragmented maintenance.

## Decision
1. **Single Canvas Surface**:
   - The live Next.js website surface is the sole canvas.
   - Anonymous visitors see a clean public landing page.
   - Authenticated admins unlock editing controls on top of the exact same live surface.
2. **Three Explicit Modes**:
   - `preview`: Clean public visitor view with zero studio chrome.
   - `content`: In-place inline text, description, button, and image editing directly on the page elements.
   - `builder`: Structural composition canvas featuring left block palette, right property inspector, and drag-and-drop.
3. **Package-First Manifest Separation**:
   - Laravel backend emits generic JSON document manifests.
   - Next.js frontend renders those manifests using modular component registries without knowing backend persistence details.

## Consequences
- No separate admin clone app required.
- Edits are visually true to public rendering.
