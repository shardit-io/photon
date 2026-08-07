import type { StorybookConfig } from "@storybook/nextjs-vite";

const config: StorybookConfig = {
	stories: [
		"../stories/**/*.stories.@(ts|tsx)",
		"../pkg/npm/ui-foundation/ui/src/**/*.stories.@(ts|tsx)",
		"../pkg/npm/photon-foundation/photon-base-kit/src/**/*.stories.@(ts|tsx)",
	],
	addons: ["@storybook/addon-a11y", "@storybook/addon-vitest"],
	framework: {
		name: "@storybook/nextjs-vite",
		options: {},
	},
	staticDirs: ["../public"],
	typescript: {
		check: false,
	},
};

export default config;
