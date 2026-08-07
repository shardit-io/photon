import { loginAsSeededAdminViaDialog } from "../support/auth";
import {
	closeWorkspacePanel,
	dispatchModeShortcut,
	expectModeQuery,
	gotoWebsite,
	openSiteWorkspaceSettingsTab,
} from "../support/photon";
import { expect, test } from "../support/test";

test("workspace is available from site settings and the top dock button stays compact", async ({
	page,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);

	const workspaceToggle = page.getByTestId("photon-workspace-toggle");
	await expect(workspaceToggle).toBeVisible();
	await expect(workspaceToggle).toContainText("Workspace");
	await expect(workspaceToggle).not.toContainText(/ctrl|cmd|shift/i);

	await closeWorkspacePanel(page);
	await dispatchModeShortcut(page, "3");
	await expectModeQuery(page, "builder");

	const workspacePanel = await openSiteWorkspaceSettingsTab(page);
	await expect(workspacePanel).toContainText("Workspace");
	await expect(
		workspacePanel.locator('[data-testid^="photon-profile-card-"]').first(),
	).toBeVisible();
	await expect(
		workspacePanel.getByTestId("photon-current-branch"),
	).toBeVisible();
	await expect(
		workspacePanel.getByTestId("photon-merge-preview"),
	).toBeVisible();
});
