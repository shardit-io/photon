import { expect, test } from "@playwright/test";

const autosaveStorageKey = "photon:autosave-enabled";

test("runtime response keeps shell regions serialized once and seeds autosave as disabled", async ({
	page,
}) => {
	await page.goto("/en", { waitUntil: "domcontentloaded" });

	const previewMarkup = await page.content();
	const serializedDocumentSegment =
		previewMarkup.match(/\\"document\\":\{[\s\S]*?\\"resources\\":\{\}/)?.[0] ??
		"";
	const serializedRegionsSegment =
		previewMarkup.match(/\\"regions\\":\{[\s\S]*?\}\},\\"pages\\":/)?.[0] ?? "";

	expect(serializedDocumentSegment).not.toContain("site-header-shell");
	expect(serializedDocumentSegment).not.toContain("site-footer-shell");
	expect(serializedDocumentSegment).not.toContain("init-landing-header");
	expect(serializedDocumentSegment).not.toContain("init-landing-footer");
	expect(
		serializedRegionsSegment.includes("site-header-shell") ||
			serializedRegionsSegment.includes("init-landing-header"),
	).toBe(true);
	expect(
		serializedRegionsSegment.includes("site-footer-shell") ||
			serializedRegionsSegment.includes("init-landing-footer"),
	).toBe(true);

	await page.goto("/en?mode=builder", { waitUntil: "domcontentloaded" });
	await expect(
		page.locator('[data-testid="photon-workspace-panel"]'),
	).toBeVisible();

	const autosaveValue = await page.evaluate(
		(storageKey) => window.localStorage.getItem(storageKey),
		autosaveStorageKey,
	);

	expect(autosaveValue).toBe("false");
});
