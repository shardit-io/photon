import type { APIRequestContext, Page } from "@playwright/test";
import {
	getAuthenticatedApiHeaders,
	loginAsSeededAdminByCookie,
	registerByApiAndCookie,
} from "../support/auth";
import { getApiBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

const expectPublicLandingContent = async (page: Page) => {
	await expect(page.locator("body")).toBeVisible();
	await expect(page.getByRole("heading").first()).toBeVisible();

	const bodyText = (await page.locator("body").innerText()).trim();
	expect(
		bodyText.length,
		"public runtime should render nonblank website content",
	).toBeGreaterThan(120);
	expect(bodyText).not.toMatch(
		/Application state|This route does not exist|404/i,
	);
};

const resolveActiveProfileId = async (
	page: Page,
	request: APIRequestContext,
) => {
	const response = await request.get(
		`${getApiBaseUrl()}/photon-profiles/v1/workspace`,
		{
			headers: await getAuthenticatedApiHeaders(page),
		},
	);

	expect(response.ok()).toBe(true);
	const payload = (await response.json()) as {
		activeWorkspace?: { profileId?: string };
		profile?: { id?: string };
		workspace?: { profileId?: string };
	};
	const profileId =
		payload.workspace?.profileId ??
		payload.activeWorkspace?.profileId ??
		payload.profile?.id;

	expect(profileId).toBeTruthy();

	return profileId as string;
};

test("anonymous profile preview request renders public page without hidden admin redirect", async ({
	baseURL,
	page,
	request,
}) => {
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	const profileId = await resolveActiveProfileId(page, request);
	await page.context().clearCookies();

	await page.goto(
		`/en?photonProfile=${profileId}&photonBranch=main&mode=preview`,
		{ waitUntil: "domcontentloaded" },
	);

	const finalUrl = new URL(page.url());
	expect(finalUrl.pathname).toBe("/en");
	expect(finalUrl.href).not.toContain("__photon-admin");
	expect(finalUrl.searchParams.get("photonProfile")).toBe(profileId);
	await expectPublicLandingContent(page);
});

test("authenticated non-manager profile preview stays on the public runtime", async ({
	baseURL,
	page,
	request,
}) => {
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	const profileId = await resolveActiveProfileId(page, request);
	await page.context().clearCookies();

	await registerByApiAndCookie({
		baseURL,
		page,
		request,
		user: {
			name: "E2E Public Preview User",
			email: `public-preview-${Date.now()}@init.kz`,
			password: "Admin123!",
		},
	});

	await page.goto(
		`/en?photonProfile=${profileId}&photonBranch=main&mode=preview`,
		{ waitUntil: "domcontentloaded" },
	);

	const finalUrl = new URL(page.url());
	const html = await page.content();

	expect(finalUrl.pathname).toBe("/en");
	expect(finalUrl.href).not.toContain("/photon-admin");
	expect(finalUrl.href).not.toContain("/login");
	expect(finalUrl.searchParams.get("photonProfile")).toBe(profileId);
	expect(html).not.toContain("__photon-admin");
	expect(html).not.toContain("PhotonAdmin");
	expect(html).not.toContain("PhotonHost");
	expect(html).not.toContain("initialWorkspace");
	expect(html).not.toContain("currentSelection");
	await expectPublicLandingContent(page);
});

test("authenticated non-manager builder intent does not loop through login", async ({
	baseURL,
	page,
	request,
}) => {
	await registerByApiAndCookie({
		baseURL,
		page,
		request,
		user: {
			name: "E2E Builder Intent User",
			email: `builder-intent-${Date.now()}@init.kz`,
			password: "Admin123!",
		},
	});

	await page.goto("/en?mode=builder", { waitUntil: "domcontentloaded" });

	let finalUrl = new URL(page.url());
	expect(finalUrl.pathname).toBe("/en");
	expect(finalUrl.href).not.toContain("/photon-admin");
	expect(finalUrl.href).not.toContain("/login");
	expect(finalUrl.searchParams.has("mode")).toBe(false);
	await expect(page.getByText("Application state")).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "This route does not exist" }),
	).toHaveCount(0);
	await expectPublicLandingContent(page);

	await page.goto("/en/photon-admin?mode=builder", {
		waitUntil: "domcontentloaded",
	});

	finalUrl = new URL(page.url());
	expect(finalUrl.pathname).toBe("/en/photon-admin");
	expect(finalUrl.href).not.toContain("/login");
	await expect(
		page.getByRole("heading", { name: "Access required" }),
	).toBeVisible();
	await expect(page.getByText("Application state")).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "This route does not exist" }),
	).toHaveCount(0);
});

test("anonymous direct admin route redirects to localized login without not-found runtime", async ({
	page,
}) => {
	await page.goto("/en/photon-admin?mode=builder", {
		waitUntil: "domcontentloaded",
	});

	const finalUrl = new URL(page.url());
	expect(finalUrl.pathname).toBe("/en/login");
	expect(finalUrl.href).not.toContain("__photon-admin");
	expect(finalUrl.searchParams.get("redirectTo")).toBe("/en/photon-admin");
	await expect(page.getByText("Application state")).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "This route does not exist" }),
	).toHaveCount(0);
	await expect(page.locator("body")).toBeVisible();
});

test("anonymous direct admin route without query redirects to localized login without runtime payload", async ({
	page,
}) => {
	await page.goto("/en/photon-admin", { waitUntil: "domcontentloaded" });

	const finalUrl = new URL(page.url());
	const html = await page.content();

	expect(finalUrl.pathname).toBe("/en/login");
	expect(finalUrl.href).not.toContain("__photon-admin");
	expect(finalUrl.searchParams.get("redirectTo")).toBe("/en/photon-admin");
	expect(html).not.toContain("__photon-admin");
	expect(html).not.toContain("PhotonAdmin");
	expect(html).not.toContain("PhotonHost");
	expect(html).not.toContain("initialWorkspace");
	expect(html).not.toContain("currentSelection");
	await expect(page.getByText("Application state")).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "This route does not exist" }),
	).toHaveCount(0);
	await expect(page.locator("body")).toBeVisible();
});

test("authenticated invalid workspace redirect stays on public admin URL", async ({
	baseURL,
	page,
	request,
}) => {
	await loginAsSeededAdminByCookie({ baseURL, page, request });

	await page.goto(
		"/en/photon-admin?photonProfile=00000000-0000-0000-0000-000000000000&photonBranch=main&mode=preview",
		{ waitUntil: "domcontentloaded" },
	);

	const finalUrl = new URL(page.url());
	expect(finalUrl.pathname).toBe("/en/photon-admin");
	expect(finalUrl.href).not.toContain("__photon-admin");
	expect(finalUrl.searchParams.has("photonProfile")).toBe(false);
	expect(finalUrl.searchParams.get("mode")).toBe("preview");
	await expect(page.locator("body")).toBeVisible();
});

test("admin preview site header internal links stay inside photon-admin", async ({
	baseURL,
	page,
	request,
}) => {
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	const profileId = await resolveActiveProfileId(page, request);

	await page.goto(
		`/en/photon-admin?photonProfile=${encodeURIComponent(profileId)}&photonBranch=main&mode=preview`,
		{ waitUntil: "domcontentloaded" },
	);

	await expect(page.getByTestId("photon-editor-dock")).toBeVisible();

	const headerInternalHrefs = await page.locator("header a").evaluateAll(
		(links) =>
			links
				.map((link) => link.getAttribute("href") ?? "")
				.filter(
					(href) =>
						href.startsWith("/") &&
						!href.startsWith("//") &&
						!href.startsWith("/_next"),
				),
	);

	expect(headerInternalHrefs.length).toBeGreaterThan(0);

	for (const href of headerInternalHrefs) {
		const targetUrl = new URL(href, "http://photon.local");

		expect(targetUrl.pathname).toMatch(/^\/(?:en|ru)\/photon-admin(?:\/|$)/);
		expect(targetUrl.searchParams.get("photonProfile")).toBe(profileId);
		expect(targetUrl.searchParams.get("photonBranch")).toBe("main");
		expect(targetUrl.searchParams.get("mode")).toBe("preview");
	}
});
