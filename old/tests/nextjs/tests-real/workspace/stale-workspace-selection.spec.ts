import { loginAsSeededAdminByCookie } from "../support/auth";
import { gotoWebsite } from "../support/photon";
import { expect, test } from "../support/test";

const staleWorkspaceId = "00000000-0000-7000-8000-000000000000";

test("invalid workspace query params are cleared instead of rendering the not-found application state", async ({
	baseURL,
	page,
	request,
}) => {
	await gotoWebsite(
		page,
		"/en",
		new URLSearchParams({
			mode: "builder",
			photonProfile: staleWorkspaceId,
			photonBranch: "main",
		}),
	);
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	await page.reload({ waitUntil: "domcontentloaded" });

	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonProfile"))
		.toBeNull();
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonBranch"))
		.toBeNull();
	await expect(page.getByText("Application state")).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "This route does not exist" }),
	).toHaveCount(0);
	await expect
		.poll(
			async () =>
				(await page.getByTestId("photon-editor-dock").isVisible().catch(() => false)) ||
				(await page.getByLabel("Электронная почта").isVisible().catch(() => false)) ||
				(await page.getByText("Photon", { exact: false }).isVisible().catch(() => false)),
			{
				timeout: 15_000,
				message:
					"Expected either authenticated studio shell or public auth form after stale workspace query cleanup",
			},
		)
		.toBe(true);
	await expect(page.locator("body")).toContainText(/Photon|Электронная почта/, {
		timeout: 15_000,
	});
});
