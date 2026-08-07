import { loginAsSeededAdminByCookie } from "../support/auth";
import { getApiBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

type WorkspaceDashboardPayload = {
	activeWorkspace?: {
		profileId?: string;
	};
	profile?: {
		id?: string;
	};
	profiles?: Array<{
		id?: string;
	}>;
};

test("admin builder keeps russian interface labels from SSR through hydration", async ({
	baseURL,
	page,
	request,
}) => {
	const token = await loginAsSeededAdminByCookie({ baseURL, page, request });
	const workspaceResponse = await request.get(
		`${getApiBaseUrl()}/photon-profiles/v1/workspace`,
		{
			headers: {
				Authorization: `Bearer ${token}`,
			},
		},
	);
	expect(workspaceResponse.ok()).toBe(true);

	const workspace =
		(await workspaceResponse.json()) as WorkspaceDashboardPayload;
	const profileId =
		workspace.activeWorkspace?.profileId ??
		workspace.profile?.id ??
		workspace.profiles?.[0]?.id;

	expect(profileId, "expected an editable workspace profile").toBeTruthy();
	expect(baseURL, "Playwright baseURL is required for SSR proof").toBeTruthy();

	if (!profileId) {
		throw new Error("Expected an editable workspace profile id");
	}

	const adminPath = `/ru/photon-admin?mode=builder&photonProfile=${encodeURIComponent(
		profileId,
	)}&photonBranch=main`;
	const ssrResponse = await request.get(`${baseURL}${adminPath}`, {
		headers: {
			Cookie: `token=${token}`,
		},
	});
	expect(ssrResponse.ok()).toBe(true);

	const ssrHtml = await ssrResponse.text();
	expect(ssrHtml).toContain("Шапка сайта");
	expect(ssrHtml).toContain("Язык");

	await page.addInitScript(
		({ key, value }) => {
			window.localStorage.setItem(key, value);
		},
		{
			key: "photon:interface-locale",
			value: "en",
		},
	);
	await page.goto(adminPath, { waitUntil: "domcontentloaded" });

	await expect(
		page.getByRole("button", { name: "Log out", exact: true }),
	).toBeVisible();
	await expect(
		page.getByText("Шапка сайта", { exact: true }).first(),
	).toBeVisible();
	await expect(page.getByText("Язык", { exact: true }).first()).toBeVisible();
	await expect(
		page.getByText("SITE HEADER SHELL", { exact: true }),
	).toHaveCount(0);
	await expect(page.getByText("LANGUAGE", { exact: true })).toHaveCount(0);
});
