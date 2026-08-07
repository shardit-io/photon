import { loginAsSeededAdminViaDialog } from "../support/auth";
import {
	closeWorkspacePanel,
	dispatchWorkspaceShortcut,
	gotoWebsite,
	openWorkspacePanel,
} from "../support/photon";
import { expect, test } from "../support/test";

test("workspace panel opens from the top panel button and the workspace shortcut", async ({
	page,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);

	const toggle = page.getByTestId("photon-workspace-toggle");
	const panel = page.locator('[data-testid="photon-workspace-panel"]');

	await expect(toggle).toBeVisible();
	await openWorkspacePanel(page);
	await expect(panel).toBeVisible();

	await closeWorkspacePanel(page);
	await expect(panel).toBeHidden();

	await dispatchWorkspaceShortcut(page);
	await expect(panel).toBeVisible();
});
