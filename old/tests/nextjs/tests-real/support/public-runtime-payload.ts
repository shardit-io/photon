import type { APIRequestContext, Page, Response } from "@playwright/test";
import { getAuthenticatedApiHeaders } from "./auth";
import { getApiBaseUrl, getE2eTestEndpointHeaders } from "./stack";
import { expect } from "./test";

const forbiddenPublicPayloadPatterns = [
	"photon-nextjs/client",
	"/studio/",
	"@dnd-kit",
	"@tiptap",
	"components/editable/",
	"marketingPhotonDocuments",
	"marketingDemoProfileStarterPresets",
	"marketingDemoDesignTemplates",
	"aurora-current",
	"profile-presets",
	"designTemplates",
] as const;

const forbiddenSerializedAdminPayloadPatterns = [
	'"workspace":',
	'\\"workspace\\":',
	'"capabilities":',
	'\\"capabilities\\":',
	'"integrations":',
	'\\"integrations\\":',
	'"pages":[',
	'\\"pages\\":[',
	'\\"pages\\":\\"$Y\\"',
	'"history":',
	'\\"history\\":',
	'"branchPolicy":',
	'\\"branchPolicy\\":',
	'"mergePreview":',
	'\\"mergePreview\\":',
	'"profileId":',
	'\\"profileId\\":',
	'"revisionId":',
	'\\"revisionId\\":',
] as const;

const trackedApiEndpoints = [
	"/api/auth/v1/me",
	"/api/app/v1/account/summary",
	"/api/photon-profiles/v1/workspace",
	"/api/photon/v1/pages/resolve",
	"/api/commerce/catalog/items",
	"/api/commerce/cart/v1/current",
] as const;

type RuntimePayload = {
	url: string;
	body: string;
};

const isRuntimeTextResponse = (response: Response) => {
	const request = response.request();
	const url = response.url();
	const resourceType = request.resourceType();
	const contentType = response.headers()["content-type"] ?? "";

	if (response.status() >= 300 && response.status() < 400) {
		return false;
	}

	if (
		resourceType !== "script" &&
		!url.includes("/_next/static/") &&
		!url.includes("/_next/") &&
		!contentType.includes("text/html") &&
		!contentType.includes("text/x-component")
	) {
		return false;
	}

	return (
		contentType.includes("javascript") ||
		contentType.includes("text/html") ||
		contentType.includes("text/x-component")
	);
};

export const collectRuntimePayloads = (page: Page) => {
	const payloads: RuntimePayload[] = [];
	const pendingReads: Array<Promise<void>> = [];

	page.on("response", (response) => {
		if (!isRuntimeTextResponse(response)) {
			return;
		}

		pendingReads.push(
			response.text().then((body) => {
				payloads.push({
					url: response.url(),
					body,
				});
			}),
		);
	});

	return {
		payloads,
		async settle() {
			const results = await Promise.allSettled(pendingReads);
			const failures = results.filter(
				(result): result is PromiseRejectedResult =>
					result.status === "rejected",
			);

			expect(
				failures.map((failure) => String(failure.reason)).join("\n"),
				"all public runtime script/html/RSC responses must be readable before payload assertions",
			).toBe("");

			return payloads;
		},
	};
};

export const expectPublicPayloadIsEditorFree = (payloads: RuntimePayload[]) => {
	for (const { url, body } of payloads) {
		const assertionPayload = `${url}\n${body}`.replace(
			/\.pnpm\/@init\+photon@file\+[^"'\s)]+\/node_modules\/@init\/photon/g,
			".pnpm/@init+photon/node_modules/@init/photon",
		);

		for (const forbiddenPattern of forbiddenPublicPayloadPatterns) {
			expect(
				url,
				`public page must not request a forbidden editor/studio chunk URL containing ${forbiddenPattern}`,
			).not.toContain(forbiddenPattern);
			expect(
				assertionPayload,
				`public JS payload must not include ${forbiddenPattern}`,
			).not.toContain(forbiddenPattern);
		}
	}
};

const stripNextDevAwaitedValueDiagnostics = (body: string) =>
	body.replace(
		/\{\\?"page\\?":\{[\s\S]{0,12000}?\\?"resources\\?":\\?"\$Y\\?",\\?"pageSettings\\?":\\?"\$Y\\?",\\?"runtimeData\\?":\\?"\$Y\\?",\\?"site\\?":\\?"\$Y\\?",\\?"pages\\?":\\?"\$Y\\?",\\?"integrations\\?":\\?"\$Y\\?",\\?"workspace\\?":\\?"\$Y\\?",\\?"capabilities\\?":\\?"\$Y\\?",\\?"revision\\?":null\}/g,
		"",
	);

export const expectPublicPayloadHasNoAdminState = (
	payloads: RuntimePayload[],
	profileId?: string,
) => {
	for (const { url, body } of payloads) {
		const assertionBody = stripNextDevAwaitedValueDiagnostics(body);

		for (const forbiddenPattern of forbiddenSerializedAdminPayloadPatterns) {
			expect(
				`${url}\n${assertionBody}`,
				`anonymous public runtime payload must not serialize admin/workspace marker ${forbiddenPattern}`,
			).not.toContain(forbiddenPattern);
		}

		if (profileId) {
			expect(
				`${url}\n${assertionBody}`,
				"anonymous public runtime payload must not serialize the active profile id",
			).not.toContain(profileId);
		}
	}
};

export const createRequestCounter = (page: Page) => {
	const counts = new Map<string, number>();

	for (const endpoint of trackedApiEndpoints) {
		counts.set(endpoint, 0);
	}

	page.on("request", (request) => {
		const url = request.url();

		for (const endpoint of trackedApiEndpoints) {
			if (url.includes(endpoint)) {
				counts.set(endpoint, (counts.get(endpoint) ?? 0) + 1);
			}
		}
	});

	return counts;
};

const getLaravelLogCounts = async (since: string) => {
	const url = new URL(
		`${getApiBaseUrl().replace(/\/api$/, "")}/__testing/request-counts`,
	);
	url.searchParams.set("since", since);
	for (const endpoint of trackedApiEndpoints) {
		url.searchParams.append("endpoint[]", endpoint);
	}
	const response = await fetch(url, {
		headers: getE2eTestEndpointHeaders(),
	});

	if (!response.ok) {
		throw new Error(
			`Laravel log request-budget collection is required for this test. The testing endpoint returned HTTP ${response.status}.`,
		);
	}

	const payload = (await response.json()) as Record<string, number>;
	const counts = new Map<string, number>();

	for (const endpoint of trackedApiEndpoints) {
		counts.set(endpoint, Number(payload[endpoint] ?? 0));
	}

	return counts;
};

export const expectEndpointCountsAtMost = (
	counts: Map<string, number>,
	bounds: Partial<Record<(typeof trackedApiEndpoints)[number], number>>,
	context: string,
) => {
	for (const [endpoint, max] of Object.entries(bounds)) {
		expect(
			counts.get(endpoint) ?? 0,
			`${context}: ${endpoint} should stay within the request budget`,
		).toBeLessThanOrEqual(max);
	}
};

export const expectLaravelLogCountsAtMost = async (
	since: string,
	bounds: Partial<Record<(typeof trackedApiEndpoints)[number], number>>,
	context: string,
) => {
	const counts = await getLaravelLogCounts(since);
	expectEndpointCountsAtMost(counts, bounds, context);
};

export const createLaravelLogSinceMarker = () => new Date().toISOString();

export const resolveActiveProfileId = async (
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

	expect(
		profileId,
		"seeded admin workspace should expose a profile id",
	).toBeTruthy();

	return profileId as string;
};

export const profilePreviewPath = (
	profileId: string,
	extra?: Record<string, string>,
) => {
	const params = new URLSearchParams({
		photonProfile: profileId,
		photonBranch: "main",
		mode: "preview",
		...extra,
	});

	return `/en?${params.toString()}`;
};

export const resolveSeededCatalogItem = async (request: APIRequestContext) => {
	const response = await request.get(
		`${getApiBaseUrl()}/commerce/catalog/items`,
	);

	expect(response.ok()).toBe(true);
	const payload = (await response.json()) as {
		data?: Array<{ id?: string; name?: string; slug?: string; type?: string }>;
	};
	const item =
		payload.data?.find(
			(candidate) =>
				candidate.type === "product" &&
				candidate.id &&
				candidate.slug &&
				candidate.name,
		) ??
		payload.data?.find(
			(candidate) => candidate.id && candidate.slug && candidate.name,
		);

	expect(
		item?.id,
		"seeded commerce catalog should expose a public item id",
	).toBeTruthy();
	expect(
		item?.slug,
		"seeded commerce catalog should expose a public item slug",
	).toBeTruthy();
	expect(
		item?.name,
		"seeded commerce catalog should expose a public item name",
	).toBeTruthy();

	return item as { id: string; name: string; slug: string };
};
