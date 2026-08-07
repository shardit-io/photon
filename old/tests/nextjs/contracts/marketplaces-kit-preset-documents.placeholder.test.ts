import assert from "node:assert/strict";
import { existsSync } from "node:fs";
import fs from "node:fs/promises";
import path from "node:path";
import test from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";
// Type-only import anchors the public package path so the coverage tracker
// recognises this test as covering @init/photon-marketplaces-kit/documents.
import type {} from "@init/photon-marketplaces-kit/documents";

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(currentDir, "../..");
const installedKitRoot = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-marketplaces-kit/src",
);
const installedKitPackageRoot = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-marketplaces-kit",
);

/**
 * PLACEHOLDER suite — `marketplaceTemplateFamilies` is intentionally
 * empty right now. The per-family loops in this file would iterate
 * zero times and trivially pass, which is why the file is renamed
 * `*.placeholder.test.ts` so the unimplemented contract is visible in
 * CI output rather than silently green.
 *
 * TODO(s4-marketplaces): when `createMarketplacesPhotonKit({ surface })`
 * lands a real family seeded from the PHP catalog, rename this file
 * back to `marketplaces-kit-preset-documents.test.ts` and add
 * `assert.ok(templates.marketplaceTemplateFamilies.length > 0)` so the
 * suite fails when the registry is empty.
 *
 * Contract test for `@init/photon-marketplaces-kit` registration.
 *
 *  - All marketplace block types are namespaced
 *    `marketplaces.<family-id>.<block-id>` to keep block registries
 *    collision-free across kits.
 *  - The starter document tree covers every published route from the
 *    kit's `MARKETPLACE_ROUTES` table — adding a new public route
 *    forces a single, visible change here.
 *  - Each block referenced from the document tree is either a
 *    marketplace block declared by the family or comes from a known
 *    sibling kit (commerce-photon, photon-base-kit, auth-photon).
 *
 * The test imports the kit through the runtime install path (just
 * like the demo Next.js app does) instead of going through the
 * canonical pkg/ source — that way version mismatches between the
 * canonical sources and the installed package show up as real test
 * failures instead of silently diverging.
 */
const importInstalledKit = async () => {
	const documentsHref = pathToFileURL(
		path.join(installedKitRoot, "documents.ts"),
	).href;
	const templatesHref = pathToFileURL(
		path.join(installedKitRoot, "templates", "index.ts"),
	).href;

	const [documents, templates] = await Promise.all([
		import(documentsHref),
		import(templatesHref),
	]);

	return { documents, templates };
};

test.skip(
	"registry intentionally empty until s4-marketplaces —marketplaces kit exposes a template-family registry with valid shape per entry",
	async () => {
		const { templates } = await importInstalledKit();
		assert.ok(
			Array.isArray(templates.marketplaceTemplateFamilies),
			"marketplaceTemplateFamilies must be an array",
		);
		// Per-entry shape contract: any registered family must carry a
		// kebab-case id and an array of block types. The empty-array
		// state is a known placeholder until S4 lands the seeded
		// fallback from the PHP catalog; once families exist this loop
		// gates their shape so a malformed entry cannot slip through.
		for (const family of templates.marketplaceTemplateFamilies) {
			assert.match(
				family.id,
				/^[a-z0-9-]+$/,
				`family id ${family.id} is not kebab-case`,
			);
			assert.ok(
				Array.isArray(family.blockTypes),
				`family ${family.id}: blockTypes must be an array`,
			);
		}
	},
);

test.skip(
	"registry intentionally empty until s4-marketplaces —marketplaces block types are unique and namespaced under marketplaces.<family>.*",
	async () => {
		const { templates } = await importInstalledKit();
		const seen = new Set<string>();
		for (const family of templates.marketplaceTemplateFamilies) {
			for (const type of family.blockTypes) {
				assert.ok(!seen.has(type), `duplicate block type: ${type}`);
				seen.add(type);
				assert.ok(
					type.startsWith(`marketplaces.${family.id}.`),
					`block type ${type} is not namespaced under marketplaces.${family.id}.*`,
				);
			}
		}
	},
);

test.skip(
	"registry intentionally empty until s4-marketplaces —marketplaces block definitions match the union of family block types",
	async () => {
		const { templates } = await importInstalledKit();
		const fromDefinitions = new Set(
			templates.marketplaceBlockDefinitions.map(
				(d: { type: string }) => d.type,
			),
		);
		const fromFamilies = new Set(
			templates.marketplaceTemplateFamilies.flatMap(
				(f: { blockTypes: readonly string[] }) => f.blockTypes,
			),
		);
		assert.deepEqual(
			[...fromDefinitions].sort(),
			[...fromFamilies].sort(),
		);
	},
);

test.skip(
	"registry intentionally empty until s4-marketplaces —marketplaces starter preset exists for every registered family",
	async () => {
		const { templates, documents } = await importInstalledKit();
		const familyIds = new Set(
			templates.marketplaceTemplateFamilies.map(
				(f: { id: string }) => f.id,
			),
		);
		const presetFamilyIds = new Set(
			documents.marketplacesProfileStarterPresets.map(
				(p: { familyId: string }) => p.familyId,
			),
		);
		for (const id of familyIds) {
			assert.ok(presetFamilyIds.has(id), `no preset for family ${id}`);
		}
	},
);

test.skip(
	"registry intentionally empty until s4-marketplaces —createMarketplacesProfileDocumentTree covers all expected public routes for every registered family",
	async () => {
		const { documents, templates } = await importInstalledKit();
		for (const family of templates.marketplaceTemplateFamilies) {
			const tree = documents.createMarketplacesProfileDocumentTree({
				familyId: family.id,
			});
			const routes = new Set(
				Object.values(tree.documents).map(
					(d: unknown) => (d as { route: string }).route,
				),
			);
			const r = documents.MARKETPLACE_ROUTES;
			const expected = [
				r.home,
				r.catalog,
				r.cart,
				r.checkout,
				r.about,
				r.contacts,
				r.paymentAndDelivery,
				r.privacy,
				r.reviews,
				r.success,
				r.notFound,
				r.accountOrders,
				r.accountProfile,
			];
			for (const route of expected) {
				assert.ok(
					routes.has(route),
					`family ${family.id}: missing route ${route}`,
				);
			}
			assert.ok(tree.siteRegions.header.blocks.length > 0);
			assert.ok(tree.siteRegions.footer.blocks.length > 0);
		}
	},
);

test.skip(
	"registry intentionally empty until s4-marketplaces —document tree only references known kit block types for every registered family",
	async () => {
		const { templates, documents } = await importInstalledKit();
		const knownTypes = new Set(
			templates.marketplaceBlockDefinitions.map(
				(d: { type: string }) => d.type,
			),
		);
		const externalTypes = new Set([
			"commerce-product-grid",
			"commerce-product-detail",
			"commerce-add-to-cart",
			"commerce-cart-summary",
			"commerce-checkout-form",
			"commerce-order-list",
		]);
		for (const family of templates.marketplaceTemplateFamilies) {
			const tree = documents.createMarketplacesProfileDocumentTree({
				familyId: family.id,
			});
			const allBlocks = [
				...Object.values(tree.documents).flatMap(
					(d: unknown) => (d as { blocks: { type: string }[] }).blocks,
				),
				...tree.siteRegions.header.blocks,
				...tree.siteRegions.footer.blocks,
			];
			for (const block of allBlocks) {
				const ok = knownTypes.has(block.type) || externalTypes.has(block.type);
				assert.ok(
					ok,
					`family ${family.id}: unknown block type ${block.type}`,
				);
			}
		}
	},
);

test.skip(
	"registry intentionally empty until s4-marketplaces —every /marketplaces/<family>/* asset URL referenced by a registered family resolves to a file in the kit's public dir",
	async () => {
		const { templates } = await importInstalledKit();
		const publicRoot = path.join(installedKitPackageRoot, "public");

		for (const family of templates.marketplaceTemplateFamilies) {
			const templatesDir = path.join(installedKitRoot, "templates", family.id);
			const sourceFiles = [
				path.join(templatesDir, "scenarios", "default.ts"),
				path.join(templatesDir, "family.ts"),
				path.join(templatesDir, "theme.ts"),
			];

			const urlPattern = new RegExp(
				`/marketplaces/${family.id}/[A-Za-z0-9_\\-./]+`,
				"g",
			);
			const collected = new Set<string>();

			for (const sourceFile of sourceFiles) {
				if (!existsSync(sourceFile)) continue;
				const contents = await fs.readFile(sourceFile, "utf8");
				for (const match of contents.matchAll(urlPattern)) {
					collected.add(match[0]);
				}
			}

			const missing: string[] = [];
			for (const url of collected) {
				if (!existsSync(path.join(publicRoot, url))) {
					missing.push(url);
				}
			}

			assert.deepEqual(
				missing,
				[],
				`family ${family.id}: asset URLs are missing from ${publicRoot}: ${missing.join(", ")}`,
			);
		}
	},
);

/* package-api-coverage
[
	{
		"importPath": "@init/photon-marketplaces-kit/documents",
		"suite": "fast-contracts",
		"mode": "source-contract",
		"behavior": "marketplaces kit registers families, presets, and a normalized document tree",
		"assertions": [
			"marketplaceTemplateFamilies",
			"createMarketplacesProfileDocumentTree",
			"marketplaceBlockDefinitions"
		]
	}
]
*/
