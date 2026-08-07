import { loginAsSeededAdminByCookie } from "../support/auth";
import { getApiBaseUrl, getAppBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

type WorkspaceDashboardPayload = {
	workspace?: {
		profileId?: string;
	};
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

test("admin builder applies sidebar shell state on SSR and keeps it stable through hydration", async ({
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
		workspace.workspace?.profileId ??
		workspace.activeWorkspace?.profileId ??
		workspace.profile?.id ??
		workspace.profiles?.[0]?.id;

	expect(profileId, "expected an editable workspace profile").toBeTruthy();

	if (!profileId) {
		throw new Error("Expected an editable workspace profile id");
	}

	const adminPath = `/ru/photon-admin?mode=builder&photonProfile=${encodeURIComponent(
		profileId,
	)}&photonBranch=main`;
	const studioUiCookie = encodeURIComponent(
		JSON.stringify({
			scopeKey: `photon:draft:ru:home:${profileId}:main:head`,
			builderSurfaceMode: "canvas",
			sidebars: {
				leftWidth: 304,
				rightWidth: 368,
				leftCollapsed: true,
				rightCollapsed: true,
			},
		}),
	);
	const ssrResponse = await request.get(`${baseURL}${adminPath}`, {
		headers: {
			Cookie: `token=${token}; photon_studio_ui=${studioUiCookie}`,
		},
	});
	expect(ssrResponse.ok()).toBe(true);

	const ssrHtml = await ssrResponse.text();
	expect(ssrHtml).toMatch(
		/aria-hidden="true"[^>]*data-testid="photon-builder-sidebar-left"/,
	);
	expect(ssrHtml).toMatch(
		/aria-hidden="true"[^>]*data-testid="photon-builder-sidebar-right"/,
	);

	await page.context().addCookies([
		{
			name: "photon_studio_ui",
			value: studioUiCookie,
			url: getAppBaseUrl(),
			sameSite: "Lax",
		},
	]);

	await page.goto(adminPath, { waitUntil: "domcontentloaded" });

	const leftSidebar = page.getByTestId("photon-builder-sidebar-left");
	const rightSidebar = page.getByTestId("photon-builder-sidebar-right");

	await expect(leftSidebar).toHaveAttribute("aria-hidden", "true");
	await expect(rightSidebar).toHaveAttribute("aria-hidden", "true");

	await page.waitForTimeout(1000);

	await expect(leftSidebar).toHaveAttribute("aria-hidden", "true");
	await expect(rightSidebar).toHaveAttribute("aria-hidden", "true");
});
