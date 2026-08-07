import { loginAsSeededAdminViaDialog } from "../support/auth";
import {
	editingModeTrigger,
	gotoWebsite,
	openWorkspacePanel,
} from "../support/photon";
import { expect, test } from "../support/test";

test("seeded admin login reveals the editor top panel on the real site", async ({
	page,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);

	await expect(page.getByTestId("photon-editor-dock")).toBeVisible();
	await expect(editingModeTrigger(page)).toBeVisible();
	await expect(
		page.getByRole("button", { name: "Log out", exact: true }),
	).toBeVisible();
	await expect(await openWorkspacePanel(page)).toBeVisible();
});
