# FL-002: Next.js Studio Shell & Mode Switcher

**Serves:** [[UC-001]], [[UC-002]], [[UC-003]]  
**Constrained by:** [[D-002]]

## Summary
Execution flow for rendering pages in Next.js adapter and executing studio mode transitions between `preview`, `content`, and `builder`.

## Files Touched
- [demo/nextjs/src/app/page.tsx](file:///home/user/ws/apps/photon/old/demo/nextjs/src/app/page.tsx)
- [pkg/npm/photon-foundation/photon/src/studio/studio-panel.tsx](file:///home/user/ws/apps/photon/old/pkg/npm/photon-foundation/photon/src/studio/studio-panel.tsx)
- [pkg/npm/photon-foundation/photon/src/studio/surfaces.tsx](file:///home/user/ws/apps/photon/old/pkg/npm/photon-foundation/photon/src/studio/surfaces.tsx)

## Execution Steps
1. Next.js page fetches document manifest from Laravel API or SSR cache.
2. `studio-panel.tsx` checks authentication state and active mode context.
3. If mode is `preview`, renders public block canvas cleanly without overlays.
4. If mode is `content`, attaches inline field editors (`surfaces.tsx`).
5. If mode is `builder`, activates left palette sidebar and right inspector properties panel.
