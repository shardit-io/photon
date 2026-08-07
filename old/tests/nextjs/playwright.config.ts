import fs from "node:fs";
import path from "node:path";
import { defineConfig, devices } from "@playwright/test";

const hostChromeExecutable = "/hostfs/opt/google/chrome/chrome";
const hostChromeLibraries = "/hostfs/usr/lib:/hostfs/opt/google/chrome";
const hasHostChrome = fs.existsSync(hostChromeExecutable);
const useHostChrome =
	hasHostChrome && process.env.PLAYWRIGHT_BROWSER !== "bundled";
const nextjsDir = process.cwd();
const outputDir =
	process.env.PLAYWRIGHT_OUTPUT_DIR ??
	path.join("/tmp", "photon-playwright-results");
const baseURL = process.env.E2E_BASE_URL ?? "http://127.0.0.1:3310";

export default defineConfig({
	testDir: "./tests",
	timeout: 60_000,
	expect: {
		timeout: 10_000,
	},
	fullyParallel: false,
	outputDir,
	forbidOnly: Boolean(process.env.CI),
	retries: process.env.CI ? 2 : 0,
	workers: 1,
	reporter: [["list"]],
	use: {
		baseURL,
		trace: "retain-on-failure",
		screenshot: "only-on-failure",
		video: "retain-on-failure",
		launchOptions: useHostChrome
			? {
					executablePath: hostChromeExecutable,
					args: ["--no-sandbox"],
					env: {
						...process.env,
						LD_LIBRARY_PATH: [process.env.LD_LIBRARY_PATH, hostChromeLibraries]
							.filter(Boolean)
							.join(":"),
					},
				}
			: {
					args: ["--no-sandbox"],
					env: {
						...process.env,
						LD_LIBRARY_PATH: [process.env.LD_LIBRARY_PATH, hostChromeLibraries]
							.filter(Boolean)
							.join(":"),
					},
				},
	},
	webServer: process.env.E2E_BASE_URL
		? undefined
		: {
				command: "pnpm build && pnpm start -- --hostname 127.0.0.1 --port 3310",
				cwd: nextjsDir,
				env: {
					...process.env,
					API_ENDPOINT: process.env.API_ENDPOINT ?? "http://127.0.0.1:8310/api",
					NEXT_PUBLIC_API_ENDPOINT:
						process.env.NEXT_PUBLIC_API_ENDPOINT ?? "http://127.0.0.1:8310/api",
					NEXT_PUBLIC_TRANSLATABLE_LOCALES:
						process.env.NEXT_PUBLIC_TRANSLATABLE_LOCALES ?? "ru,en",
					TRANSLATABLE_LOCALES: process.env.TRANSLATABLE_LOCALES ?? "ru,en",
					NEXT_PUBLIC_PHOTON_DEMO_ACCESS:
						process.env.NEXT_PUBLIC_PHOTON_DEMO_ACCESS ?? "true",
				},
				url: baseURL,
				timeout: 180_000,
				reuseExistingServer: true,
			},
	projects: [
		{
			name: "chromium",
			use: { ...devices["Desktop Chrome"] },
		},
	],
});
