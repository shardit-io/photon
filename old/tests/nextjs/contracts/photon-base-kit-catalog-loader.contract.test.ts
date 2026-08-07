import assert from "node:assert/strict";
import test from "node:test";

/**
 * Contract test for `@init/photon-base-kit`'s `loadPhotonProfileCatalog`
 * — the runtime helper that fetches the live profile-template catalog
 * from the PHP backend with the in-package TS fallback. This is the
 * surface that closes the user request: "npm части фреймворка просто
 * фетчим это все только когда нужно".
 *
 * The loader resolves through the runtime install path so dist drift
 * shows up here.
 */
import {
	loadPhotonProfileCatalog,
	photonBaseProfileCatalogFallback,
} from "@init/photon-base-kit";

test("photonBaseProfileCatalogFallback slugs match PhotonProfileTemplateSeeder parity", () => {
	assert.deepEqual(
		photonBaseProfileCatalogFallback.families.map((f) => f.slug).sort(),
		["aurora-current", "init-landing"],
	);
	assert.deepEqual(
		photonBaseProfileCatalogFallback.colorSchemes.map((c) => c.slug).sort(),
		["citrus-punch", "ember-noir", "midnight-aqua", "mint-ledger", "neon-orchid"],
	);
	assert.deepEqual(
		photonBaseProfileCatalogFallback.designPresets.map((d) => d.slug).sort(),
		["aurora-current", "init-landing"],
	);
	const templateSlugs = new Set(
		photonBaseProfileCatalogFallback.templates.map((t) => t.slug),
	);
	assert.deepEqual(
		[...templateSlugs].sort(),
		["aurora-current-template", "init-landing-template"],
	);
});

test("loadPhotonProfileCatalog logs swallowed fetch failure via console.warn", async () => {
	const originalWarn = console.warn;
	let warnFired = false;
	console.warn = () => {
		warnFired = true;
	};
	try {
		const catalog = await loadPhotonProfileCatalog({
			backendUrl: "http://does-not-exist.invalid",
			fetchImpl: () =>
				Promise.reject(new Error("network unreachable")) as unknown as Promise<Response>,
		});
		assert.deepEqual(catalog, photonBaseProfileCatalogFallback);
	} finally {
		console.warn = originalWarn;
	}
	assert.equal(warnFired, true, "console.warn must fire when loader swallows error");
});

test("loadPhotonProfileCatalog falls back when backend returns malformed envelope", async () => {
	const originalWarn = console.warn;
	console.warn = () => {};
	try {
		const malformed: typeof fetch = (async () =>
			new Response(JSON.stringify({}), {
				status: 200,
				headers: { "content-type": "application/json" },
			})) as typeof fetch;
		const catalog = await loadPhotonProfileCatalog({
			backendUrl: "http://laravel.test",
			fetchImpl: malformed,
		});
		assert.deepEqual(catalog, photonBaseProfileCatalogFallback);
	} finally {
		console.warn = originalWarn;
	}
});

test("photonBaseProfileCatalogFallback is non-empty and shape-conformant", () => {
	assert.ok(photonBaseProfileCatalogFallback.templates.length > 0);
	assert.ok(photonBaseProfileCatalogFallback.families.length > 0);
	assert.ok(photonBaseProfileCatalogFallback.colorSchemes.length > 0);
	assert.ok(photonBaseProfileCatalogFallback.designPresets.length > 0);
	for (const template of photonBaseProfileCatalogFallback.templates) {
		assert.ok(template.slug.length > 0, "template slug must be non-empty");
		assert.equal(typeof template.position, "number");
	}
	for (const family of photonBaseProfileCatalogFallback.families) {
		assert.ok(family.slug.length > 0);
	}
});

test("loadPhotonProfileCatalog returns the typed fallback when fetch fails", async () => {
	const catalog = await loadPhotonProfileCatalog({
		backendUrl: "http://does-not-exist.invalid",
		fetchImpl: () =>
			Promise.reject(new Error("network unreachable")) as unknown as Promise<Response>,
	});
	assert.deepEqual(catalog, photonBaseProfileCatalogFallback);
});

test("loadPhotonProfileCatalog parses the live PHP catalog shape", async () => {
	const stub: typeof fetch = ((url: string) => {
		const path = new URL(url).pathname;
		const map: Record<string, unknown> = {
			"/api/photon-profiles/v1/profile-templates": {
				data: [
					{
						slug: "stub-template",
						locale: "en",
						family_slug: "stub-family",
						color_scheme_slug: "stub-scheme",
						design_preset_slug: "stub-preset",
						name: "Stub",
						summary: "A stubbed template",
						structure: { nodes: [] },
						copy: {},
						meta: {},
						position: 0,
					},
				],
			},
			"/api/photon-profiles/v1/template-families": {
				data: [
					{
						slug: "stub-family",
						name: "Stub Family",
						summary: null,
						meta: {},
						position: 0,
					},
				],
			},
			"/api/photon-profiles/v1/color-schemes": {
				data: [
					{
						slug: "stub-scheme",
						name: "Stub Scheme",
						tokens: {},
						meta: {},
						position: 0,
					},
				],
			},
			"/api/photon-profiles/v1/design-presets": {
				data: [
					{
						slug: "stub-preset",
						name: "Stub Preset",
						tokens: {},
						meta: {},
						position: 0,
					},
				],
			},
		};
		const body = map[path];
		assert.ok(body !== undefined, `unexpected path ${path}`);
		return Promise.resolve(
			new Response(JSON.stringify(body), {
				status: 200,
				headers: { "content-type": "application/json" },
			}),
		);
	}) as typeof fetch;

	const catalog = await loadPhotonProfileCatalog({
		backendUrl: "http://laravel.test",
		fetchImpl: stub,
	});
	assert.equal(catalog.templates[0].slug, "stub-template");
	assert.equal(catalog.templates[0].familySlug, "stub-family");
	assert.equal(catalog.families[0].slug, "stub-family");
	assert.equal(catalog.colorSchemes[0].slug, "stub-scheme");
	assert.equal(catalog.designPresets[0].slug, "stub-preset");
});
