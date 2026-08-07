import { expect, test } from "../support/test";

test("public runtime keeps initial load and payload inside the E2E budget", async ({
	page,
}) => {
	const jsResponses: Array<{ url: string; bytes: number }> = [];

	page.on("response", async (response) => {
		const request = response.request();
		const url = response.url();

		if (request.resourceType() !== "script" || !url.includes("/_next/")) {
			return;
		}

		const lengthHeader = response.headers()["content-length"];
		const bytes = lengthHeader ? Number(lengthHeader) : 0;

		if (Number.isFinite(bytes)) {
			jsResponses.push({ url, bytes });
		}
	});

	const startedAt = Date.now();
	await page.goto("/en", { waitUntil: "domcontentloaded" });
	const loadMs = Date.now() - startedAt;
	const navigation = await page.evaluate(() => {
		const [entry] = performance.getEntriesByType(
			"navigation",
		) as PerformanceNavigationTiming[];

		return {
			domContentLoadedMs: entry.domContentLoadedEventEnd - entry.startTime,
			loadEventMs: entry.loadEventEnd - entry.startTime,
			transferSize: entry.transferSize,
		};
	});
	const nextJsBytes = jsResponses.reduce(
		(sum, response) => sum + response.bytes,
		0,
	);

	expect(loadMs).toBeLessThan(12_000);
	expect(navigation.domContentLoadedMs).toBeLessThan(6_000);
	expect(navigation.loadEventMs).toBeLessThan(9_000);
	expect(nextJsBytes).toBeLessThan(2_500_000);
});

test("public page interactions stay responsive enough to catch jank regressions", async ({
	page,
}) => {
	await page.goto("/en", { waitUntil: "domcontentloaded" });

	const frameBudget = await page.evaluate(async () => {
		const frames: number[] = [];
		let previous = performance.now();

		await new Promise<void>((resolve) => {
			const deadline = performance.now() + 1_000;
			const tick = (timestamp: number) => {
				frames.push(timestamp - previous);
				previous = timestamp;

				if (timestamp >= deadline) {
					resolve();
					return;
				}

				requestAnimationFrame(tick);
			};

			requestAnimationFrame(tick);
		});

		const longFrames = frames.filter((duration) => duration > 50).length;
		const averageFrameMs =
			frames.reduce((sum, duration) => sum + duration, 0) / frames.length;

		return { averageFrameMs, longFrames };
	});

	expect(frameBudget.averageFrameMs).toBeLessThan(35);
	expect(frameBudget.longFrames).toBeLessThan(5);
});
