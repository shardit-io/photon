import { expect, test } from "@playwright/test";
import {
	commitPreset,
	gotoBuilder,
	readonlyBadgeSelector,
	readonlyOverlaySelector,
	waitForSiteCssVar,
} from "../support/workspace-test-utils";

test("opens historical revisions in readonly mode and can branch from history", async ({
	page,
}) => {
	await gotoBuilder(page);
	await page
		.locator('[data-testid="photon-profile-card-campaign-branch-profile"]')
		.click();
	await commitPreset(page, "init-landing");
	await waitForSiteCssVar(page, "--photon-site-background", "#f8f3ed");

	const historyRows = page.locator('[data-testid^="photon-history-revision-"]');
	await expect(historyRows).toHaveCount(2);

	const historicalRevisionTestId = await historyRows
		.nth(1)
		.getAttribute("data-testid");
	const historicalRevisionId = historicalRevisionTestId?.replace(
		"photon-history-revision-",
		"",
	);

	expect(historicalRevisionId).toBeTruthy();

	await historyRows.nth(1).click();
	await expect(page.locator(readonlyBadgeSelector)).toBeVisible();
	await expect(page.locator(readonlyOverlaySelector)).toBeVisible();
	await waitForSiteCssVar(page, "--photon-site-background", "#081321");

	await page
		.locator('[data-testid="photon-create-branch-input"]')
		.fill("history-branch");
	await page.locator('[data-testid="photon-create-branch-submit"]').click();
	await expect(
		page.locator('[data-testid="photon-current-branch"]'),
	).toContainText("history-branch");
	await expect(page.locator(readonlyBadgeSelector)).toHaveCount(0);

	await page.keyboard.press("Control+Shift+2");
	await expect(page).toHaveURL(/mode=content/);
});

test("mode changes from a revision-scoped workspace clear detached revision state", async ({
	page,
}) => {
	await gotoBuilder(page);
	await page
		.locator('[data-testid="photon-profile-card-campaign-branch-profile"]')
		.click();
	await commitPreset(page, "init-landing");

	const historyRows = page.locator('[data-testid^="photon-history-revision-"]');
	await historyRows.nth(1).click();
	await expect(page.locator(readonlyBadgeSelector)).toBeVisible();
	await expect(page.locator(readonlyOverlaySelector)).toBeVisible();
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonRevision"))
		.not.toBeNull();

	await page.keyboard.press("Control+Shift+2");
	await expect(page).toHaveURL(/mode=content/);
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonRevision"))
		.toBeNull();
	await expect(page.locator(readonlyBadgeSelector)).toHaveCount(0);
	await expect(page.locator(readonlyOverlaySelector)).toHaveCount(0);

	await page.keyboard.press("Control+Shift+3");
	await expect(page).toHaveURL(/mode=builder/);
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonRevision"))
		.toBeNull();
	await expect(page.locator(readonlyBadgeSelector)).toHaveCount(0);
	await expect(page.locator(readonlyOverlaySelector)).toHaveCount(0);
});

test("switching branches hydrates the canvas for the selected branch head", async ({
	page,
}) => {
	await gotoBuilder(page);
	await waitForSiteCssVar(page, "--photon-site-background", "#081321");

	await page
		.locator('[data-testid="photon-create-branch-input"]')
		.fill("campaign-run");
	await page.locator('[data-testid="photon-create-branch-submit"]').click();
	await expect(
		page.locator('[data-testid="photon-current-branch"]'),
	).toContainText("campaign-run");

	await commitPreset(page, "init-landing");
	await waitForSiteCssVar(page, "--photon-site-background", "#f8f3ed");

	await page.locator('[data-testid="photon-branch-card-main"]').click();
	await expect(
		page.locator('[data-testid="photon-current-branch"]'),
	).toContainText("main");
	await waitForSiteCssVar(page, "--photon-site-background", "#081321");

	await page.locator('[data-testid="photon-branch-card-campaign-run"]').click();
	await expect(
		page.locator('[data-testid="photon-current-branch"]'),
	).toContainText("campaign-run");
	await waitForSiteCssVar(page, "--photon-site-background", "#f8f3ed");
});
