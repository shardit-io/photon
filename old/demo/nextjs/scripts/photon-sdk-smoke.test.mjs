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
} from "@init/photon/sdk";

test("coerceInterfaceLocale supports kz without binary collapse", () => {
	assert.equal(
		coerceInterfaceLocale("kz", {
			supported: ["en", "ru", "kz"],
			fallback: "en",
		}),
		"kz",
	);
	assert.equal(
		coerceInterfaceLocale("de", { supported: ["en", "ru"], fallback: "en" }),
		"en",
	);
	assert.equal(
		coerceInterfaceLocale("en-GB", { supported: ["en"], fallback: "ru" }),
		"en",
	);
	assert.equal(
		coerceInterfaceLocale(undefined, { supported: ["en"], fallback: "ru" }),
		"ru",
	);
});

test("createPhotonKit stamps kind discriminator and isPhotonInstallableKit narrows on it", () => {
	const k = createPhotonKit({ key: "k", label: "K", modules: [] });
	assert.equal(k.kind, "photon-installable-kit");
	assert.equal(isPhotonInstallableKit(k), true);

	assert.equal(
		isPhotonInstallableKit({ key: "legacy", label: "L", modules: [] }),
		true,
		"legacy kind-less kits are still recognised during the migration",
	);
	assert.equal(
		isPhotonInstallableKit({
			kind: "photon-module",
			module: "m",
			label: "M",
			blocks: [],
		}),
		false,
		"explicit photon-module discriminator must NOT be misclassified as a kit",
	);
});

const stubFetch =
	(overrides = {}) =>
	async (url) => {
		const path = String(url);
		for (const [key, response] of Object.entries(overrides)) {
			if (path.includes(key)) {
				return response;
			}
		}
		if (path.includes("/api/photon-profiles/v1/profile-templates")) {
			return new Response(
				JSON.stringify({
					data: [
						{
							slug: "aurora-current-template",
							locale: "en",
							family_slug: "aurora-current",
							color_scheme_slug: "midnight-aqua",
							design_preset_slug: "aurora-current",
							name: "Aurora",
							summary: null,
							structure: { snapshotRef: "x" },
							copy: null,
							meta: null,
							position: 10,
						},
					],
				}),
				{ status: 200 },
			);
		}
		if (path.includes("/api/photon-profiles/v1/template-families")) {
			return new Response(
				JSON.stringify({
					data: [
						{
							slug: "aurora-current",
							name: "Aurora",
							summary: null,
							meta: null,
							position: 10,
						},
					],
				}),
				{ status: 200 },
			);
		}
		return new Response(JSON.stringify({ data: [] }), { status: 200 });
	};

test("fetchPhotonProfileCatalog normalises PHP snake_case → camelCase", async () => {
	const c = await fetchPhotonProfileCatalog({
		backendUrl: "http://x",
		fetchImpl: stubFetch(),
	});
	assert.equal(c.templates[0].slug, "aurora-current-template");
	assert.equal(c.templates[0].familySlug, "aurora-current");
	assert.equal(c.templates[0].colorSchemeSlug, "midnight-aqua");
	assert.equal(c.families[0].slug, "aurora-current");
});

test("fetchPhotonProfileCatalog returns fallback on fetch error", async () => {
	const fb = {
		...emptyPhotonProfileCatalog,
		families: [
			{
				slug: "fb",
				name: "fb",
				summary: null,
				meta: null,
				position: 0,
			},
		],
	};
	const failing = stubFetch({
		"/profile-templates": new Response("boom", { status: 500 }),
	});
	const c = await fetchPhotonProfileCatalog({
		backendUrl: "http://x",
		fetchImpl: failing,
		fallback: fb,
	});
	assert.equal(c.families[0].slug, "fb");
});

test("fetchPhotonProfileCatalog rethrows without fallback", async () => {
	const failing = stubFetch({
		"/profile-templates": new Response("boom", { status: 503 }),
	});
	await assert.rejects(() =>
		fetchPhotonProfileCatalog({
			backendUrl: "http://x",
			fetchImpl: failing,
		}),
	);
});

test("fetchPhotonProfileCatalog hits the live PHP catalog at :8000 and returns canonical TS slugs", async () => {
	const c = await fetchPhotonProfileCatalog({
		backendUrl: "http://laravel:8000",
		locale: "en",
	});
	assert.ok(c.templates.length > 0, "templates non-empty");
	assert.ok(c.colorSchemes.some((s) => s.slug === "midnight-aqua"));
	assert.ok(c.designPresets.some((p) => p.slug === "aurora-current"));
	assert.ok(
		c.templates.some((t) => t.slug === "aurora-current-template"),
		"aurora-current-template seeded",
	);
});
