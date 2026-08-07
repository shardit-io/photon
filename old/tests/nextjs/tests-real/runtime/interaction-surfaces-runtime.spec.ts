import {
	loginAsSeededAdminViaDialog,
	logoutViaTopPanel,
} from "../support/auth";
import {
	closeWorkspacePanel,
	dispatchModeShortcut,
	expectModeQuery,
	gotoWebsite,
	openBuilderSurfacesSurface,
	saveDocument,
} from "../support/photon";
import { expect, test } from "../support/test";

const pageSaveMatcher = /\/photon\/v1\/pages\//;

test("builder surfaces edit auth copy, preview alternate surfaces, and persist through reload", async ({
	page,
}) => {
	const editedDescription = `Surface sign in copy ${Date.now()}`;

	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);
	await expect(page.getByTestId("photon-workspace-toggle")).toBeVisible();
	await closeWorkspacePanel(page);
	await dispatchModeShortcut(page, "3");
	await expectModeQuery(page, "builder");

	let surfaces = await openBuilderSurfacesSurface(page);
	await surfaces.getByRole("button", { name: /Default sign in/ }).click();
	const descriptionEditor = surfaces
		.getByTestId("photon-field-editor-interaction-surface-auth-default-description")
		.locator("textarea");
	await expect(descriptionEditor).toBeVisible();
	await expect(descriptionEditor).toHaveValue("Sign in to continue.");
	await page.waitForLoadState("networkidle").catch(() => {});
	await page.waitForTimeout(500);
	await descriptionEditor.fill(editedDescription);
	await expect(descriptionEditor).toHaveValue(editedDescription);

	await surfaces.getByRole("button", { name: /Publish content sign in/ }).click();
	await surfaces.getByRole("button", { name: "Preview", exact: true }).click();
	await expect(
		page.getByRole("dialog").getByText(
			"To publish an article, sign in to your account or create a new one.",
		),
	).toBeVisible();
	await page.keyboard.press("Escape");
	await expect(page.getByRole("dialog")).toBeHidden();

	await surfaces.getByRole("button", { name: /Local draft reverted/ }).click();
	await surfaces.getByRole("button", { name: "Preview toast" }).click();
	await expect(
		page.locator("[data-sonner-toast]").filter({
			hasText: "Local draft reverted",
		}),
	).toBeVisible();

	const saveResponse = page.waitForResponse(
		(response) =>
			response.request().method() === "PUT" &&
			pageSaveMatcher.test(response.url()) &&
			response.status() === 200,
	);
	await saveDocument(page);
	await saveResponse;
	await page.reload({ waitUntil: "domcontentloaded" });
	await dispatchModeShortcut(page, "3");
	surfaces = await openBuilderSurfacesSurface(page);
	await surfaces.getByRole("button", { name: /Default sign in/ }).click();
	await expect(
		surfaces
			.getByTestId("photon-field-editor-interaction-surface-auth-default-description")
			.locator("textarea"),
	).toHaveValue(editedDescription);

	await logoutViaTopPanel(page);
	await page.getByRole("button", { name: /^Sign in$/ }).first().click();
	await expect(page.getByRole("dialog").getByText(editedDescription)).toBeVisible();
});
