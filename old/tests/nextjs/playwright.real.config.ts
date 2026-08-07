import fs from "node:fs";
import path from "node:path";
import { defineConfig, devices } from "@playwright/test";
import { resolveE2eAppBaseUrl } from "./tests-real/support/e2e-defaults";

const hostChromeExecutable = "/hostfs/opt/google/chrome/chrome";
const hostChromeLibraries = "/hostfs/usr/lib:/hostfs/opt/google/chrome";
const hasHostChrome = fs.existsSync(hostChromeExecutable);
const useHostChrome =
	hasHostChrome && process.env.PLAYWRIGHT_BROWSER !== "bundled";
const baseURL = resolveE2eAppBaseUrl();
const outputDir =
	process.env.PLAYWRIGHT_OUTPUT_DIR ??
	path.join("/tmp", "photon-playwright-real-results");
const shouldStartLocalNext = process.env.PLAYWRIGHT_START_WEBSERVER === "1";
const webServerApiEndpoint =
	process.env.API_ENDPOINT ?? "http://127.0.0.1:8310/api";

export default defineConfig({
	testDir: "./tests-real",
	timeout: 90_000,
	expect: {
		timeout: 15_000,
	},
	fullyParallel: false,
	outputDir,
	forbidOnly: Boolean(process.env.CI),
	retries: process.env.CI ? 1 : 0,
	workers: 1,
	reporter: [["list"]],
	webServer: shouldStartLocalNext
		? {
				command:
					"bash -lc 'rm -f .next/dev/lock && pnpm dev --hostname 127.0.0.1 --port 3310'",
				env: {
					...process.env,
					API_ENDPOINT: webServerApiEndpoint,
					NEXT_PUBLIC_API_ENDPOINT:
						process.env.NEXT_PUBLIC_API_ENDPOINT ?? webServerApiEndpoint,
				},
				url: baseURL,
				timeout: 120_000,
				reuseExistingServer: true,
			}
		: undefined,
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
				},
	},
	projects: [
		{
			name: "chromium",
			use: { ...devices["Desktop Chrome"] },
		},
	],
});
