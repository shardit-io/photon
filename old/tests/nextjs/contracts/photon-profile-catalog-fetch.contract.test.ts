import assert from "node:assert/strict";
import test from "node:test";

import {
	coerceInterfaceLocale,
	createPhotonKit,
	isPhotonInstallableKit,
} from "@init/photon";
import {
	emptyPhotonProfileCatalog,
	fetchPhotonProfileCatalog,
	type PhotonProfileCatalog,
} from "@init/photon/sdk";

const PHP_RESPONSE_FIXTURE = {
	templates: {
		data: [
			{
				slug: "aurora-current-template",
				locale: "en",
				family_slug: "aurora-current",
				color_scheme_slug: "midnight-aqua",
				design_preset_slug: "aurora-current",
				name: "Aurora Current Template",
				summary: "The default aurora showcase blueprint.",
				structure: { snapshotRef: "marketing-demo-template/aurora-current" },
				copy: null,
				meta: null,
				position: 10,
			},
		],
	},
	families: {
		data: [
			{
				slug: "aurora-current",
				name: "Aurora Current",
				summary: "The default Aurora glossy dark builder presentation family.",
				meta: { appearance: "dark" },
				position: 10,
			},
		],
	},
	colorSchemes: {
		data: [
			{
				slug: "midnight-aqua",
				name: "Midnight Aqua",
				tokens: {
					appearance: "dark",
					colorTokens: { accentColor: "#14b8a6" },
				},
				meta: null,
				position: 10,
			},
		],
	},
	designPresets: {
		data: [
			{
				slug: "aurora-current",
				name: "Aurora Current",
				tokens: {
					appearance: "dark",
					recommendedColorSchemeId: "midnight-aqua",
				},
				meta: null,
				position: 10,
			},
		],
	},
};

const stubFetch = (overrides: Partial<Record<string, Response>> = {}) =>
	(async (url: string | URL): Promise<Response> => {
		const path = typeof url === "string" ? url : url.toString();
		const overrideResponse = Object.entries(overrides).find(([key]) =>
			path.includes(key),
		)?.[1];

		if (overrideResponse !== undefined) {
			return overrideResponse;
		}

		if (path.includes("/api/photon-profiles/v1/profile-templates")) {
			return new Response(JSON.stringify(PHP_RESPONSE_FIXTURE.templates), {
				status: 200,
				headers: { "content-type": "application/json" },
			});
		}
		if (path.includes("/api/photon-profiles/v1/template-families")) {
			return new Response(JSON.stringify(PHP_RESPONSE_FIXTURE.families), {
				status: 200,
				headers: { "content-type": "application/json" },
			});
		}
		if (path.includes("/api/photon-profiles/v1/color-schemes")) {
			return new Response(JSON.stringify(PHP_RESPONSE_FIXTURE.colorSchemes), {
				status: 200,
				headers: { "content-type": "application/json" },
			});
		}
		if (path.includes("/api/photon-profiles/v1/design-presets")) {
			return new Response(JSON.stringify(PHP_RESPONSE_FIXTURE.designPresets), {
				status: 200,
				headers: { "content-type": "application/json" },
			});
		}

		throw new Error(`Unexpected fetch path: ${path}`);
	}) as typeof fetch;

test("fetchPhotonProfileCatalog normalises PHP snake_case → camelCase", async () => {
	const catalog = await fetchPhotonProfileCatalog({
		backendUrl: "http://laravel:8000",
		fetchImpl: stubFetch(),
	});

	assert.equal(catalog.templates.length, 1);
	const template = catalog.templates[0];
	assert.equal(template.slug, "aurora-current-template");
	assert.equal(template.familySlug, "aurora-current");
	assert.equal(template.colorSchemeSlug, "midnight-aqua");
	assert.equal(template.designPresetSlug, "aurora-current");

	assert.equal(catalog.families[0].slug, "aurora-current");
	assert.equal(catalog.colorSchemes[0].slug, "midnight-aqua");
	assert.equal(catalog.designPresets[0].slug, "aurora-current");
});

test("fetchPhotonProfileCatalog returns fallback on non-2xx without throwing", async () => {
	const fallback: PhotonProfileCatalog = {
		...emptyPhotonProfileCatalog,
		families: [
			{
				slug: "fallback-family",
				name: "Fallback",
				summary: null,
				meta: null,
				position: 0,
			},
		],
	};

	const failing = stubFetch({
		"/profile-templates": new Response("oops", { status: 500 }),
	});

	const catalog = await fetchPhotonProfileCatalog({
		backendUrl: "http://laravel:8000",
		fallback,
		fetchImpl: failing,
	});

	assert.equal(catalog.families[0].slug, "fallback-family");
});

test("fetchPhotonProfileCatalog rethrows when no fallback is provided", async () => {
	const failing = stubFetch({
		"/template-families": new Response("oops", { status: 503 }),
	});

	await assert.rejects(() =>
		fetchPhotonProfileCatalog({
			backendUrl: "http://laravel:8000",
			fetchImpl: failing,
		}),
	);
});

test("fetchPhotonProfileCatalog treats malformed envelope (200 OK without data array) as failure", async () => {
	const malformed = stubFetch({
		"/profile-templates": new Response(JSON.stringify({}), {
			status: 200,
			headers: { "content-type": "application/json" },
		}),
	});

	await assert.rejects(
		() =>
			fetchPhotonProfileCatalog({
				backendUrl: "http://laravel:8000",
				fetchImpl: malformed,
			}),
		/malformed envelope/,
	);

	const fallback: PhotonProfileCatalog = {
		...emptyPhotonProfileCatalog,
		families: [
			{
				slug: "fallback-family",
				name: "Fallback",
				summary: null,
				meta: null,
				position: 0,
			},
		],
	};

	const catalog = await fetchPhotonProfileCatalog({
		backendUrl: "http://laravel:8000",
		fallback,
		fetchImpl: stubFetch({
			"/profile-templates": new Response(JSON.stringify({}), {
				status: 200,
				headers: { "content-type": "application/json" },
			}),
		}),
	});
	assert.equal(catalog.families[0].slug, "fallback-family");
});

test("fetchPhotonProfileCatalog returns fallback when AbortSignal already aborted", async () => {
	const controller = new AbortController();
	controller.abort();

	const respectingAbort: typeof fetch = (async (
		_url: string | URL,
		init?: RequestInit,
	): Promise<Response> => {
		if (init?.signal?.aborted) {
			throw new DOMException("Aborted", "AbortError");
		}
		return new Response(JSON.stringify({ data: [] }), {
			status: 200,
			headers: { "content-type": "application/json" },
		});
	}) as typeof fetch;

	const fallback: PhotonProfileCatalog = {
		...emptyPhotonProfileCatalog,
		families: [
			{
				slug: "abort-fallback",
				name: "Abort Fallback",
				summary: null,
				meta: null,
				position: 0,
			},
		],
	};

	const catalog = await fetchPhotonProfileCatalog({
		backendUrl: "http://laravel:8000",
		signal: controller.signal,
		fallback,
		fetchImpl: respectingAbort,
	});
	assert.equal(catalog.families[0].slug, "abort-fallback");
});

test("fetchPhotonProfileCatalog preserves wildcard locale rows ('*' is not coerced)", async () => {
	const wildcardStub: typeof fetch = (async (
		url: string | URL,
	): Promise<Response> => {
		const path = typeof url === "string" ? url : url.toString();
		if (path.includes("/profile-templates")) {
			return new Response(
				JSON.stringify({
					data: [
						{
							slug: "wildcard-template",
							locale: "*",
							family_slug: "aurora-current",
							color_scheme_slug: null,
							design_preset_slug: null,
							name: "Wildcard",
							summary: null,
							structure: null,
							copy: null,
							meta: null,
							position: 1,
						},
					],
				}),
				{ status: 200, headers: { "content-type": "application/json" } },
			);
		}
		return new Response(JSON.stringify({ data: [] }), {
			status: 200,
			headers: { "content-type": "application/json" },
		});
	}) as typeof fetch;

	const catalog = await fetchPhotonProfileCatalog({
		backendUrl: "http://laravel:8000",
		locale: "kz",
		fetchImpl: wildcardStub,
	});
	assert.equal(catalog.templates[0].locale, "*");
});

test("coerceInterfaceLocale returns input when supported, fallback otherwise", () => {
	assert.equal(
		coerceInterfaceLocale("en", { supported: ["en", "ru", "kz"], fallback: "en" }),
		"en",
	);
	assert.equal(
		coerceInterfaceLocale("kz", { supported: ["en", "ru", "kz"], fallback: "en" }),
		"kz",
	);
	assert.equal(
		coerceInterfaceLocale("de", { supported: ["en", "ru", "kz"], fallback: "en" }),
		"en",
	);
	assert.equal(
		coerceInterfaceLocale(undefined, {
			supported: ["en", "ru"],
			fallback: "ru",
		}),
		"ru",
	);
	assert.equal(
		coerceInterfaceLocale("en-GB", { supported: ["en"], fallback: "ru" }),
		"en",
	);
});

test("createPhotonKit auto-stamps kind discriminator and isPhotonInstallableKit narrows on it", () => {
	const kit = createPhotonKit({ key: "demo", label: "Demo", modules: [] });
	assert.equal(kit.kind, "photon-installable-kit");
	assert.equal(isPhotonInstallableKit(kit), true);

	const systemKit = createPhotonKit({
		kind: "photon-system-kit",
		key: "system",
		label: "System",
		modules: [],
	});
	assert.equal(systemKit.kind, "photon-system-kit");
	assert.equal(isPhotonInstallableKit(systemKit), true);

	const moduleEntry = {
		kind: "photon-module" as const,
		module: "demo",
		label: "Demo Module",
		blocks: [],
	};
	assert.equal(isPhotonInstallableKit(moduleEntry), false);

	const legacyKit = { key: "legacy", label: "Legacy", modules: [] };
	assert.equal(
		isPhotonInstallableKit(legacyKit),
		false,
		"isPhotonInstallableKit reads kit.kind only — duck-typed kit literals must NOT be misidentified as installable",
	);
});
