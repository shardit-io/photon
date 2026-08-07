import {
	getAuthenticatedApiHeaders,
	loginAsSeededAdminViaDialog,
} from "../support/auth";
import { gotoWebsite, openWorkspacePanel } from "../support/photon";
import { createProfile } from "../support/profile-workflows";
import { expect, test } from "../support/test";

/* package-api-coverage
[
	{
		"importPath": "@init/photon-nextjs/server",
		"suite": "real-stack",
		"mode": "real-browser-api-db",
		"behavior": "init landing preset creates a real profile and SSR header through API and browser flow",
		"assertions": [
			"createProfile(page, profileName, \"preset\"",
			"presetValue: \"init-landing\"",
			"ssrHeader.getByRole(\"link\", { name: \"Форматы\" })"
		]
	}
]
*/

const parseRgbChannels = (value: string) =>
	value
		.replace(/[^\d\s,]/g, "")
		.split(/[,\s]+/)
		.filter(Boolean)
		.slice(0, 3)
		.map((channel) => Number(channel));

const fetchWorkspaceDashboard = async (
	page: Parameters<typeof getAuthenticatedApiHeaders>[0],
	request: {
		get: (
			url: string,
			options: { headers: Record<string, string> },
		) => Promise<{ ok: () => boolean; json: () => Promise<unknown> }>;
	},
) => {
	const response = await request.get(
		`${process.env.API_ENDPOINT ?? "http://127.0.0.1:8310/api"}/photon-profiles/v1/workspace`,
		{
			headers: await getAuthenticatedApiHeaders(page),
		},
	);
	expect(response.ok()).toBe(true);
	return (await response.json()) as {
		activeWorkspace?: { profileId?: string };
		currentPresetId?: null | string;
		profiles?: Array<{ id: string; key: string; name: string }>;
		workspace?: { branch?: string; profileId?: string };
	};
};

const fetchResolvedHeaderType = async (
	page: Parameters<typeof getAuthenticatedApiHeaders>[0],
	request: {
		get: (
			url: string,
			options: { headers: Record<string, string> },
		) => Promise<{ ok: () => boolean; json: () => Promise<unknown> }>;
	},
	profileId: string,
	locale: "en" | "ru" = "en",
) => {
	const response = await request.get(
		`${process.env.API_ENDPOINT ?? "http://127.0.0.1:8310/api"}/photon/v1/pages/resolve?path=%2F&workspace[profileId]=${encodeURIComponent(profileId)}&workspace[branch]=main`,
		{
			headers: {
				...(await getAuthenticatedApiHeaders(page)),
				"X-Locale": locale,
			},
		},
	);
	expect(response.ok()).toBe(true);
	const payload = (await response.json()) as {
		site?: {
			regions?: {
				header?: {
					document?: {
						blocks?: Array<{ type?: string }>;
					};
				};
			};
		};
	};
	return payload.site?.regions?.header?.document?.blocks?.[0]?.type ?? null;
};

test("init landing preset creates the expected landing and keeps header non-sticky in content mode", async ({
	baseURL,
	browser,
	page,
	request,
}) => {
	const profileName = `Init Landing Profile ${Date.now()}`;

	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);

	await openWorkspacePanel(page);
	await createProfile(page, profileName, "preset", {
		presetValue: "init-landing",
	});

	let createdProfileId: null | string = null;
	await expect
		.poll(async () => {
			const nextWorkspace = await fetchWorkspaceDashboard(page, request);
			const createdProfile = nextWorkspace.profiles?.find(
				(profile) => profile.name === profileName,
			);

			if (
				createdProfile &&
				nextWorkspace.activeWorkspace?.profileId === createdProfile.id
			) {
				createdProfileId = createdProfile.id;
				return createdProfile.id;
			}

			return null;
		})
		.toBeTruthy();

	expect(createdProfileId).toBeTruthy();
	await expect
		.poll(async () =>
			createdProfileId
				? fetchResolvedHeaderType(page, request, createdProfileId)
				: null,
		)
		.toBe("init-landing-header");
	await expect
		.poll(async () =>
			createdProfileId
				? fetchResolvedHeaderType(page, request, createdProfileId, "ru")
				: null,
		)
		.toBe("init-landing-header");

	if (!baseURL) {
		throw new Error("Playwright baseURL is required for SSR validation");
	}

	const authHeaders = await getAuthenticatedApiHeaders(page);
	const authToken = authHeaders.Authorization?.replace(/^Bearer\s+/u, "");

	if (!authToken) {
		throw new Error("Expected authenticated bearer token");
	}

	const ssrContext = await browser.newContext({
		baseURL,
		javaScriptEnabled: false,
	});
	const ssrPage = await ssrContext.newPage();

	await gotoWebsite(
		ssrPage,
		"/en",
		new URLSearchParams({
			mode: "preview",
			photonBranch: "main",
			photonProfile: createdProfileId ?? "",
		}),
	);
	const ssrHeader = ssrPage.getByTestId("photon-init-landing-header");
	await expect(ssrHeader.getByRole("link", { name: "Форматы" })).toBeVisible();
	await expect(
		ssrHeader.getByRole("link", { name: "Преимущества" }),
	).toBeVisible();
	await expect(
		ssrHeader.getByRole("link", { name: "Стоимость" }),
	).toBeVisible();
	await expect(ssrHeader.getByRole("link", { name: "Этапы" })).toBeVisible();
	await expect(
		ssrHeader.getByRole("link", { name: "Обсудить сайт" }),
	).toBeVisible();
	await expect(ssrPage.getByLabel("Toggle menu")).toHaveCount(0);

	await ssrContext.addCookies([
		{
			name: "token",
			value: authToken,
			url: baseURL,
			httpOnly: true,
			sameSite: "Lax",
		},
	]);
	await gotoWebsite(
		ssrPage,
		"/en",
		new URLSearchParams({
			mode: "content",
			photonBranch: "main",
			photonProfile: createdProfileId ?? "",
		}),
	);
	await expect(
		ssrPage.getByText(
			"Content mode is live. Click the real title, paragraph or image on the website and edit it in place without leaving the public surface.",
		),
	).toHaveCount(0);
	await ssrContext.close();

	await gotoWebsite(
		page,
		"/en",
		new URLSearchParams({
			mode: "preview",
			photonBranch: "main",
			photonProfile: createdProfileId ?? "",
		}),
	);
	await expect(
		page.getByRole("heading", {
			name: /Разрабатываем сайты.*под задачу и рост/i,
		}),
	).toBeVisible();
	await expect(
		page.getByText("Один визуал, несколько форматов запуска сайта"),
	).toBeVisible();
	await expect(page.getByTestId("photon-editor-dock")).toBeVisible();
	await expect(page.getByText("Photon 2026")).toHaveCount(0);
	await expect(page.getByText("Ежедневно с 09:00 до 18:00")).toHaveCount(0);
	const previewHeader = page.getByTestId("photon-init-landing-header");
	const dock = page.getByTestId("photon-editor-dock");
	await expect(previewHeader).toBeVisible();
	const [dockBox, previewHeaderBox] = await Promise.all([
		dock.boundingBox(),
		previewHeader.boundingBox(),
	]);
	expect(dockBox).toBeTruthy();
	expect(previewHeaderBox).toBeTruthy();
	expect(Math.round(previewHeaderBox?.y ?? 0)).toBeGreaterThanOrEqual(
		Math.round((dockBox?.y ?? 0) + (dockBox?.height ?? 0) - 8),
	);

	await gotoWebsite(
		page,
		"/en",
		new URLSearchParams({
			mode: "builder",
			photonBranch: "main",
			photonProfile: createdProfileId ?? "",
		}),
	);
	const builderThemeRoot = page.getByTestId("photon-builder-theme-root");
	await expect(builderThemeRoot).toBeVisible();
	await expect(page.getByTestId("photon-builder-sidebar-left")).toBeVisible();
	const builderShell = await builderThemeRoot.evaluate((element) =>
		getComputedStyle(element).getPropertyValue("--photon-builder-shell").trim(),
	);
	const [shellRed = 0, shellGreen = 0, shellBlue = 0] =
		parseRgbChannels(builderShell);
	expect(shellRed).toBeGreaterThan(150);
	expect(shellGreen).toBeGreaterThan(140);
	expect(shellBlue).toBeGreaterThan(130);

	await gotoWebsite(
		page,
		"/en",
		new URLSearchParams({
			mode: "preview",
			photonBranch: "main",
			photonProfile: createdProfileId ?? "",
		}),
	);
	const processSection = page
		.locator("section")
		.filter({
			has: page.getByRole("heading", {
				name: /Путь от задачи до запуска без лишней бюрократии/i,
			}),
		})
		.first();
	await expect(processSection).toBeVisible();
	const [viewportSize, processBox] = await Promise.all([
		page.viewportSize(),
		processSection.boundingBox(),
	]);
	expect(viewportSize).toBeTruthy();
	expect(processBox).toBeTruthy();
	expect(
		Math.abs((processBox?.width ?? 0) - (viewportSize?.width ?? 0)),
	).toBeLessThanOrEqual(4);

	await gotoWebsite(
		page,
		"/en",
		new URLSearchParams({
			mode: "content",
			photonBranch: "main",
			photonProfile: createdProfileId ?? "",
		}),
	);
	await expect
		.poll(() => new URL(page.url()).pathname)
		.toBe("/en/photon-admin");
	await expect
		.poll(() => new URL(page.url()).searchParams.get("mode"))
		.toBe("content");
	const header = page.getByTestId("photon-init-landing-header");
	await expect(header).toBeVisible();
	await header
		.getByRole("button")
		.filter({ hasText: /EN|RU|Language|Язык/i })
		.first()
		.click();
	await page.getByRole("menuitemradio").filter({ hasText: /RU/i }).click();
	await expect.poll(() => new URL(page.url()).pathname).toBe("/photon-admin");
	await expect
		.poll(() => new URL(page.url()).searchParams.get("mode"))
		.toBe("content");
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonProfile"))
		.toBe(createdProfileId);
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonBranch"))
		.toBe("main");
	await expect(header).toBeVisible();

	const topBeforeScroll = await header.evaluate((element) =>
		Math.round(element.getBoundingClientRect().top),
	);
	await page.evaluate(() => window.scrollTo({ top: 900, behavior: "instant" }));
	await page.waitForTimeout(250);
	const topAfterScroll = await header.evaluate((element) =>
		Math.round(element.getBoundingClientRect().top),
	);

	await expect(
		page.getByText(
			"Content mode is live. Click the real title, paragraph or image on the website and edit it in place without leaving the public surface.",
		),
	).toHaveCount(0);
	await expect(page.getByLabel("Toggle menu")).toHaveCount(0);
	expect(topBeforeScroll).toBeGreaterThanOrEqual(0);
	expect(topAfterScroll).toBeLessThan(-100);
});
