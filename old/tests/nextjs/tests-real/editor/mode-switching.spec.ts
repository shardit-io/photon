import { loginAsSeededAdminViaDialog } from "../support/auth";
import {
	closeWorkspacePanel,
	dispatchModeShortcut,
	editingModeTrigger,
	expectModeQuery,
	gotoWebsite,
	switchModeViaTopPanel,
} from "../support/photon";
import { expect, test } from "../support/test";

/* package-api-coverage
[
	{
		"importPath": "@init/photon-nextjs/server",
		"suite": "real-stack",
		"mode": "real-browser-ui",
		"behavior": "mode switching stays synchronized through real browser navigation",
		"assertions": [
			"switchModeViaTopPanel(page, \"Content\")",
			"expectModeQuery(page, \"builder\")",
			"dispatchModeShortcut(page, \"2\")"
		]
	},
	{
		"importPath": "@init/photon-nextjs/client",
		"suite": "real-stack",
		"mode": "real-browser-ui",
		"behavior": "workspace mode controls stay synchronized through real browser client navigation",
		"assertions": [
			"switchModeViaTopPanel(page, \"Content\")",
			"editingModeTrigger(page)",
			"dispatchModeShortcut(page, \"3\")"
		]
	}
]
*/

test("mode switching stays in sync through the top panel select", async ({
	page,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);
	await closeWorkspacePanel(page);
	await page.waitForTimeout(500);

	await switchModeViaTopPanel(page, "Content");
	await expectModeQuery(page, "content");
	await expect(editingModeTrigger(page)).toContainText("Content");
	await page.waitForTimeout(250);

	const contentModeUrl = page.url();
	const headerLinks = page.locator("header a[href]");
	const targetHeaderLinkIndex = await headerLinks.evaluateAll((links) => {
		const currentPath = window.location.pathname;

		return links.findIndex((link) => {
			const href = link.getAttribute("href");

			if (!href || href.startsWith("#")) {
				return false;
			}

			const targetUrl = new URL(href, window.location.href);

			return targetUrl.pathname !== currentPath;
		});
	});

	expect(targetHeaderLinkIndex).toBeGreaterThanOrEqual(0);
	await headerLinks.nth(targetHeaderLinkIndex).click();
	await page.waitForTimeout(500);
	expect(page.url()).toBe(contentModeUrl);

	await switchModeViaTopPanel(page, "Preview");
	await expectModeQuery(page, "preview");
	await expect(editingModeTrigger(page)).toContainText("Preview");
	await page.waitForTimeout(250);

	await dispatchModeShortcut(page, "3");
	await expectModeQuery(page, "builder");
	await expect(editingModeTrigger(page)).toContainText("Builder");
	await page.waitForTimeout(250);

	await dispatchModeShortcut(page, "1");
	await expectModeQuery(page, "preview");
	await expect(editingModeTrigger(page)).toContainText("Preview");
	await page.waitForTimeout(250);

	await dispatchModeShortcut(page, "2");
	await expectModeQuery(page, "content");
	await page.waitForTimeout(500);
	await expectModeQuery(page, "content");
});
