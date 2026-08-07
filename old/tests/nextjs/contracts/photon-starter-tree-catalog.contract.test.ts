import assert from "node:assert/strict";
import test from "node:test";

import {
	createBaseStarterProfileTree,
	type PhotonProfileCatalog,
} from "@init/photon-base-kit";
import { createPhotonStarterProfileTree } from "@init/photon-nextjs";

/**
 * Contract: when the server-boundary loader supplies a PhotonProfileCatalog,
 * createBaseStarterProfileTree (and its photon-nextjs wrapper) must enrich
 * the resulting starter tree with metadata from the matching catalog row —
 * not from the in-package marketing-demo fixture. This pins AC-3 of the
 * "wire NPM consumers to fetched catalog" initiative.
 */

const buildCatalog = (
	override: Partial<
		PhotonProfileCatalog["templates"][number]
	> = {},
): PhotonProfileCatalog => ({
	templates: [
		{
			slug: "aurora-current-template",
			locale: "en",
			familySlug: "aurora-current",
			colorSchemeSlug: "midnight-aqua",
			designPresetSlug: "init-landing",
			name: "Catalog-Sourced Aurora",
			summary: "Live PHP row",
			structure: null,
			copy: null,
			meta: { fromBackend: true },
			position: 10,
			...override,
		},
	],
	families: [
		{
			slug: "aurora-current",
			name: "Aurora Current",
			summary: null,
			meta: null,
			position: 10,
		},
	],
	colorSchemes: [
		{
			slug: "midnight-aqua",
			name: "Midnight Aqua",
			tokens: null,
			meta: null,
			position: 10,
		},
	],
	designPresets: [
		{
			slug: "init-landing",
			name: "Init Landing",
			tokens: null,
			meta: null,
			position: 10,
		},
	],
});

test("createBaseStarterProfileTree applies catalog template metadata to the home document", () => {
	const catalog = buildCatalog();
	const tree = createBaseStarterProfileTree(
		"en",
		{ type: "preset", sourceId: "aurora-current-template" },
		{ catalog },
	);
	const homeDocument = tree.pages.home.document;

	assert.equal(homeDocument.id, "photon-aurora-current-template");
	assert.equal(homeDocument.name, "Catalog-Sourced Aurora");
	assert.equal(
		(tree.meta as Record<string, unknown>).source,
		"photon-starter",
	);
	const catalogTemplateMeta = (tree.meta as Record<string, unknown>)
		.catalogTemplate as Record<string, unknown> | undefined;
	assert.ok(catalogTemplateMeta, "expected meta.catalogTemplate to be present");
	assert.equal(catalogTemplateMeta.slug, "aurora-current-template");
	assert.equal(catalogTemplateMeta.familySlug, "aurora-current");
	assert.equal(catalogTemplateMeta.colorSchemeSlug, "midnight-aqua");
	assert.equal(catalogTemplateMeta.designPresetSlug, "init-landing");
});

test("createPhotonStarterProfileTree threads the catalog through to base-kit metadata", () => {
	const catalog = buildCatalog({ name: "Photon-NextJS Threaded Name" });
	const tree = createPhotonStarterProfileTree(
		"en",
		{ type: "template", sourceId: "aurora-current-template" },
		{ catalog },
	) as { pages: { home: { document: { name: string; id: string } } } };

	assert.equal(tree.pages.home.document.name, "Photon-NextJS Threaded Name");
	assert.equal(tree.pages.home.document.id, "photon-aurora-current-template");
});

test("createBaseStarterProfileTree falls back to in-kit fixture when catalog has no matching slug", () => {
	const catalog = buildCatalog();
	const tree = createBaseStarterProfileTree(
		"en",
		{ type: "preset", sourceId: "aurora-current" },
		{ catalog },
	);
	// `aurora-current` (preset id) is not present as a template slug in the
	// catalog above, so the kit must keep the in-package fixture name and
	// not crash.
	assert.notEqual(tree.pages.home.document.name, "Catalog-Sourced Aurora");
	assert.equal(
		(tree.meta as Record<string, unknown>).catalogTemplate,
		undefined,
	);
});

test("createBaseStarterProfileTree honours wildcard '*' locale rows from the catalog", () => {
	const catalog = buildCatalog({ locale: "*", name: "Wildcard Row" });
	const tree = createBaseStarterProfileTree(
		"en",
		{ type: "preset", sourceId: "aurora-current-template" },
		{ catalog },
	);
	assert.equal(tree.pages.home.document.name, "Wildcard Row");
});
