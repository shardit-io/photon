import type { APIRequestContext } from "@playwright/test";
import { getApiBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

/* package-api-coverage
[
	{
		"importPath": "@init/photon-nextjs/server",
		"suite": "real-stack",
		"mode": "real-browser-ssr",
		"behavior": "selected profile content is present in SSR HTML before hydration",
		"assertions": [
			"javaScriptEnabled: false",
			"page.getByRole(\"heading\", { name: uniqueTitle })",
			"/photon/v1/pages/resolve"
		]
	}
]
*/

const loginAsSeededAdmin = async ({
	baseURL,
	request,
}: {
	baseURL: null | string | undefined;
	request: APIRequestContext;
}) => {
	if (!baseURL) {
		throw new Error("Playwright baseURL is required for cookie-based auth");
	}

	const response = await request.post(`${getApiBaseUrl()}/auth/v1/login`, {
		data: {
			email: "admin@init.kz",
			password: "Admin123!",
		},
	});

	expect(response.ok()).toBe(true);

	const payload = (await response.json()) as { token: string };

	return {
		baseURL,
		token: payload.token,
	};
};

test("selected profile content is present in SSR html before hydration", async ({
	baseURL,
	browser,
	request,
}) => {
	const auth = await loginAsSeededAdmin({ baseURL, request });
	const createProfileResponse = await request.post(
		`${getApiBaseUrl()}/photon-profiles/v1/profiles`,
		{
			data: {
				name: "SSR Guard Profile",
				source: {
					type: "blank",
				},
			},
			headers: {
				Authorization: `Bearer ${auth.token}`,
			},
		},
	);
	expect(createProfileResponse.ok()).toBe(true);
	const createdProfile = (await createProfileResponse.json()) as {
		profile: { id: string };
	};
	const profileId = createdProfile.profile.id;

	const resolveResponse = await request.get(
		`${getApiBaseUrl()}/photon/v1/pages/resolve?path=%2F&workspace[profileId]=${encodeURIComponent(profileId)}&workspace[branch]=main`,
		{
			headers: {
				Authorization: `Bearer ${auth.token}`,
				"X-Locale": "en",
			},
		},
	);
	expect(resolveResponse.ok()).toBe(true);
	const resolvedPage = (await resolveResponse.json()) as {
		document: {
			blocks: Array<{
				id: string;
				props?: Record<string, unknown>;
			}>;
		};
		page: {
			key: string;
			navigationRoute?: null | string;
			route: string;
		};
		pageSettings?: Record<string, unknown>;
		resources?: Record<string, unknown>;
		site?: Record<string, unknown>;
		workspace: {
			headRevisionId: string;
		};
	};

	const uniqueTitle = `SSR profile title ${Date.now()}`;
	const nextDocument = structuredClone(resolvedPage.document);
	const heroBlock = nextDocument.blocks.find(
		(block) => block.id === "hero-spotlight",
	);

	if (
		!heroBlock ||
		typeof heroBlock.props !== "object" ||
		heroBlock.props === null
	) {
		throw new Error("Expected hero-spotlight block with editable props");
	}

	heroBlock.props.title = uniqueTitle;

	const saveResponse = await request.put(
		`${getApiBaseUrl()}/photon/v1/pages/${encodeURIComponent(resolvedPage.page.key)}`,
		{
			data: {
				path: resolvedPage.page.navigationRoute ?? resolvedPage.page.route,
				document: nextDocument,
				resources: resolvedPage.resources ?? {},
				pageSettings: resolvedPage.pageSettings ?? {},
				site: resolvedPage.site ?? {},
				workspace: {
					profileId,
					branch: "main",
				},
				expectedHeadRevisionId: resolvedPage.workspace.headRevisionId,
				saveMode: "manual",
			},
			headers: {
				Authorization: `Bearer ${auth.token}`,
				"X-Locale": "en",
			},
		},
	);
	expect(saveResponse.ok()).toBe(true);

	const context = await browser.newContext({
		baseURL: auth.baseURL,
		javaScriptEnabled: false,
	});
	await context.addCookies([
		{
			name: "token",
			value: auth.token,
			url: auth.baseURL,
			httpOnly: true,
			sameSite: "Lax",
		},
	]);

	const page = await context.newPage();
	await page.goto(
		`/en?mode=content&photonProfile=${encodeURIComponent(profileId)}&photonBranch=main`,
		{
			waitUntil: "domcontentloaded",
		},
	);

	await expect(page.getByRole("heading", { name: uniqueTitle })).toBeVisible();
	await expect(page.locator("body")).toContainText(uniqueTitle);

	await context.close();
});
