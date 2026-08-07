import { getApiBaseUrl, getAppBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

const loginAsSeededAdmin = async (
	request: Parameters<typeof test>[0]["request"],
) => {
	const response = await request.post(`${getApiBaseUrl()}/auth/v1/login`, {
		data: {
			email: "admin@init.kz",
			password: "Admin123!",
		},
	});

	expect(response.ok()).toBe(true);

	return (await response.json()) as { token: string };
};

test("guest requests cannot force a draft profile through photonProfile query params", async ({
	browser,
	request,
}) => {
	const activeResolveResponse = await request.get(
		`${getApiBaseUrl()}/photon/v1/pages/resolve?path=%2F`,
		{
			headers: {
				"X-Locale": "en",
			},
		},
	);
	expect(activeResolveResponse.ok()).toBe(true);
	const activeResolved = (await activeResolveResponse.json()) as {
		document: {
			blocks: Array<{
				id: string;
				props?: Record<string, unknown>;
			}>;
		};
	};
	const activeHero = activeResolved.document.blocks.find(
		(block) => block.id === "hero-spotlight",
	);

	if (!activeHero || typeof activeHero.props?.title !== "string") {
		throw new Error("Expected active public page to expose a hero title");
	}

	const activeTitle = activeHero.props.title;
	const admin = await loginAsSeededAdmin(request);
	const createProfileResponse = await request.post(
		`${getApiBaseUrl()}/photon-profiles/v1/profiles`,
		{
			data: {
				name: "Hidden Draft Profile",
				source: {
					type: "blank",
				},
			},
			headers: {
				Authorization: `Bearer ${admin.token}`,
			},
		},
	);
	expect(createProfileResponse.ok()).toBe(true);
	const createdProfile = (await createProfileResponse.json()) as {
		profile: { id: string };
	};
	const profileId = createdProfile.profile.id;

	const draftResolveResponse = await request.get(
		`${getApiBaseUrl()}/photon/v1/pages/resolve?path=%2F&workspace[profileId]=${encodeURIComponent(profileId)}&workspace[branch]=main`,
		{
			headers: {
				Authorization: `Bearer ${admin.token}`,
				"X-Locale": "en",
			},
		},
	);
	expect(draftResolveResponse.ok()).toBe(true);
	const draftResolved = (await draftResolveResponse.json()) as {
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

	const uniqueDraftTitle = `PRIVATE DRAFT ${Date.now()}`;
	const nextDocument = structuredClone(draftResolved.document);
	const draftHero = nextDocument.blocks.find(
		(block) => block.id === "hero-spotlight",
	);

	if (
		!draftHero ||
		typeof draftHero.props !== "object" ||
		draftHero.props === null
	) {
		throw new Error("Expected draft hero block with editable props");
	}

	draftHero.props.title = uniqueDraftTitle;

	const saveResponse = await request.put(
		`${getApiBaseUrl()}/photon/v1/pages/${encodeURIComponent(draftResolved.page.key)}`,
		{
			data: {
				path: draftResolved.page.navigationRoute ?? draftResolved.page.route,
				document: nextDocument,
				resources: draftResolved.resources ?? {},
				pageSettings: draftResolved.pageSettings ?? {},
				site: draftResolved.site ?? {},
				workspace: {
					profileId,
					branch: "main",
				},
				expectedHeadRevisionId: draftResolved.workspace.headRevisionId,
				saveMode: "manual",
			},
			headers: {
				Authorization: `Bearer ${admin.token}`,
				"X-Locale": "en",
			},
		},
	);
	expect(saveResponse.ok()).toBe(true);

	const guestDraftApiResponse = await request.get(
		`${getApiBaseUrl()}/photon/v1/pages/resolve?path=%2F&workspace[profileId]=${encodeURIComponent(profileId)}&workspace[branch]=main`,
		{
			headers: {
				"X-Locale": "en",
			},
		},
	);
	expect(guestDraftApiResponse.ok()).toBe(true);
	const guestDraftApi = (await guestDraftApiResponse.json()) as {
		workspace?: { profileId?: string; branch?: string };
		document: {
			blocks: Array<{
				id: string;
				props?: Record<string, unknown>;
			}>;
		};
	};
	const guestHero = guestDraftApi.document.blocks.find(
		(block) => block.id === "hero-spotlight",
	);
	expect(guestDraftApi.workspace?.profileId).not.toBe(profileId);
	expect(guestDraftApi.workspace?.branch).toBe("main");
	expect(guestHero?.props?.title).toBe(activeTitle);

	const context = await browser.newContext({
		baseURL: getAppBaseUrl(),
	});
	const page = await context.newPage();
	await page.goto(
		`/en?photonProfile=${encodeURIComponent(profileId)}&photonBranch=main`,
		{ waitUntil: "domcontentloaded" },
	);

	await expect(page.locator("body")).not.toContainText(uniqueDraftTitle);
	await expect(page.locator("body")).toContainText(activeTitle);

	await context.close();
});
