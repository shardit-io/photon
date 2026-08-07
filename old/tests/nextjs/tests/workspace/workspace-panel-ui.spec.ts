import { expect, test } from "@playwright/test";
import {
	gotoBuilder,
	workspacePanelSelector,
} from "../support/workspace-test-utils";

const workspaceToggleSelector = '[data-testid="photon-workspace-toggle"]';

const readPanelRect = async (page: Parameters<typeof gotoBuilder>[0]) =>
	page.locator(workspacePanelSelector).evaluate((element) => {
		const styles = getComputedStyle(element);

		return {
			left: Number.parseFloat(styles.left),
			top: Number.parseFloat(styles.top),
			width: Number.parseFloat(styles.width),
			height: Number.parseFloat(styles.height),
		};
	});

const expectHeadingToBecomeEditable = async (
	page: Parameters<typeof gotoBuilder>[0],
) => {
	const heading = page.getByRole("heading", {
		name: "One framework, two editor personalities",
	});

	await expect(heading).toBeVisible();
	await heading.click();
	await expect(
		page.locator('input[value="One framework, two editor personalities"]'),
	).toBeVisible();
};

const ensureBuilderCanvasVisible = async (
	page: Parameters<typeof gotoBuilder>[0],
) => {
	const featureGrid = page.locator(
		'[data-testid="marketing-demo-feature-grid"]',
	);

	if ((await featureGrid.count()) > 0) {
		try {
			await expect(featureGrid).toBeVisible({ timeout: 2_000 });
			return;
		} catch {
			await page
				.getByRole("button", { name: "Canvas", exact: true })
				.first()
				.click();
		}
	}

	await expect(featureGrid).toBeVisible({ timeout: 10_000 });
};

test("top dock workspace toggle survives studio remounts and content mode stays editable", async ({
	page,
}) => {
	await gotoBuilder(page);
	await expect(page.locator(workspaceToggleSelector)).toBeVisible();

	await page.locator(workspaceToggleSelector).click();
	await expect(page.locator(workspacePanelSelector)).toBeHidden();

	await page.keyboard.press("Control+Shift+1");
	await expect(page).toHaveURL(/\/en(?:\?.*)?$/);
	await page.keyboard.press("Control+Shift+2");
	await expect(page).toHaveURL(/mode=content/);
	await expect(page.locator(workspaceToggleSelector)).toBeVisible();

	await page.locator(workspaceToggleSelector).click();
	await expect(page.locator(workspacePanelSelector)).toBeVisible();
	await expectHeadingToBecomeEditable(page);
});

test("workspace hotkey toggles the panel without colliding with browser close shortcuts", async ({
	page,
}) => {
	await gotoBuilder(page);
	await expect(page.locator(workspacePanelSelector)).toBeVisible();

	await page.keyboard.press("Control+Shift+Period");
	await expect(page.locator(workspacePanelSelector)).toBeHidden();
	await expect(page.locator(workspaceToggleSelector)).toBeVisible();

	await page.keyboard.press("Control+Shift+Period");
	await expect(page.locator(workspacePanelSelector)).toBeVisible();
});

test("builder mode remains editable after shortcut navigation", async ({
	page,
}) => {
	await gotoBuilder(page, "en", "preview");
	await page.keyboard.press("Control+Shift+3");
	await expect(page).toHaveURL(/mode=builder/);
	await ensureBuilderCanvasVisible(page);
	await expectHeadingToBecomeEditable(page);
});

test("drag and resize workspace panel persist across reloads", async ({
	page,
}) => {
	await gotoBuilder(page);

	const dragHandle = page.locator(
		'[data-testid="photon-workspace-panel-drag-handle"]',
	);
	const initialRect = await readPanelRect(page);
	const dragBox = await dragHandle.boundingBox();

	if (!dragBox) {
		throw new Error("Workspace panel drag handle is not available");
	}

	await page.mouse.move(
		dragBox.x + dragBox.width / 2,
		dragBox.y + dragBox.height / 2,
	);
	await page.mouse.down();
	await page.mouse.move(
		dragBox.x + dragBox.width / 2 - 140,
		dragBox.y + dragBox.height / 2 + 60,
		{ steps: 8 },
	);
	await page.mouse.up();

	const resizeHandle = page.locator(
		'[data-testid="photon-workspace-panel-resize-se"]',
	);
	const resizeBox = await resizeHandle.boundingBox();

	if (!resizeBox) {
		throw new Error("Workspace panel resize handle is not available");
	}

	await page.mouse.move(
		resizeBox.x + resizeBox.width / 2,
		resizeBox.y + resizeBox.height / 2,
	);
	await page.mouse.down();
	await page.mouse.move(
		resizeBox.x + resizeBox.width / 2 - 70,
		resizeBox.y + resizeBox.height / 2 - 120,
		{ steps: 8 },
	);
	await page.mouse.up();

	const movedRect = await readPanelRect(page);

	expect(movedRect.left).toBeLessThan(initialRect.left - 100);
	expect(movedRect.top).toBeGreaterThan(initialRect.top + 30);
	expect(movedRect.width).toBeLessThan(initialRect.width - 40);
	expect(movedRect.height).toBeLessThan(initialRect.height - 80);

	await page.reload({ waitUntil: "domcontentloaded" });
	await expect(page.locator(workspacePanelSelector)).toBeVisible();

	const reloadedRect = await readPanelRect(page);

	expect(reloadedRect.left).toBeCloseTo(movedRect.left, 0);
	expect(reloadedRect.top).toBeCloseTo(movedRect.top, 0);
	expect(reloadedRect.width).toBeCloseTo(movedRect.width, 0);
	expect(reloadedRect.height).toBeCloseTo(movedRect.height, 0);
});

test("mobile keeps a visible workspace reopen control after the panel is closed", async ({
	page,
}) => {
	await page.setViewportSize({ width: 390, height: 844 });
	await gotoBuilder(page);

	await expect(page.locator(workspaceToggleSelector)).toBeVisible();
	await page.locator('[data-testid="photon-workspace-panel-close"]').click();
	await expect(page.locator(workspacePanelSelector)).toBeHidden();
	await expect(page.locator(workspaceToggleSelector)).toBeVisible();

	await page.locator(workspaceToggleSelector).click();
	await expect(page.locator(workspacePanelSelector)).toBeVisible();
});
