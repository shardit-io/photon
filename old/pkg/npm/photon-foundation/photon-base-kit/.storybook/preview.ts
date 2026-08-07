import type { Preview } from "@storybook/react-vite";

// Block adaptivity (GAPS B2): kit blocks adapt to canvas width via Tailwind
// `@min-[Npx]:` container variants that resolve against the nearest ancestor with
// `container-type`. In the real app that ancestor is `[data-photon-surface-region]`
// (site-surface-canvas.tsx / public.tsx); Storybook has NO such ancestor, so a
// FULL-BLOCK story (e.g. an init-landing section) would render in the base/narrow
// layout. Do NOT add a GLOBAL decorator here — it would change the existing
// InitStatWidget baseline (BaseKitThemeMatrix). Instead, wrap such a story
// per-story:
//
//   const SurfaceRegion = (Story) => (
//     <div data-photon-surface-region style={{ containerType: "inline-size" }}>
//       <Story />
//     </div>
//   );
//   export const MyFullBlock = { decorators: [SurfaceRegion] };
//
const preview: Preview = {
	parameters: {
		a11y: {
			test: "error",
		},
	},
};

export default preview;
