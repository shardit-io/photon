import { loginAsSeededAdminByCookie } from "../support/auth";
import { expect, test } from "../support/test";

test("logout clears SSR-seeded admin runtime privileges without a full redirect", async ({
	baseURL,
	page,
	request,
}) => {
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	await page.goto("/en/photon-admin?mode=preview", {
		waitUntil: "domcontentloaded",
	});

	await expect(page.getByTestId("photon-editor-dock")).toBeVisible();
	await expect(
		page.getByRole("button", { name: "Log out", exact: true }),
	).toBeVisible();

	await page.getByRole("button", { name: "Log out", exact: true }).click();

	await expect(
		page.getByRole("button", { name: "Log out", exact: true }),
	).not.toBeVisible();
	await expect(page.getByTestId("photon-editor-dock")).not.toBeVisible();
	await expect(page.getByTestId("photon-workspace-panel")).not.toBeVisible();
});
