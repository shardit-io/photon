import { defineConfig, devices } from "@playwright/test";

export default defineConfig({
	testDir: "./tests-storybook-visual",
	timeout: 30_000,
	expect: {
		timeout: 10_000,
	},
	fullyParallel: false,
	retries: 0,
	reporter: [["list"]],
	use: {
		baseURL: process.env.STORYBOOK_URL ?? "http://127.0.0.1:6006",
		trace: "retain-on-failure",
	},
	projects: [
		{
			name: "chromium",
			use: {
				...devices["Desktop Chrome"],
				viewport: { width: 1440, height: 1100 },
			},
		},
	],
});
