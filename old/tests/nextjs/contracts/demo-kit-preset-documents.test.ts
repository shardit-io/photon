import assert from "node:assert/strict";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import test from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";
import { resolveSourcePath } from "./support/source-paths";

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(currentDir, "../..");
const runtimeDocumentsPath = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-base-kit/src/documents.ts",
);
const runtimeThemesPath = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-base-kit/src/themes/index.ts",
);
const canonicalBaseKitRoot = path.resolve(
	resolveSourcePath("pkg/npm/photon-foundation/photon-base-kit/src"),
);
const canonicalDocumentsPath = path.join(canonicalBaseKitRoot, "documents.ts");
const canonicalThemesPath = path.join(canonicalBaseKitRoot, "themes/index.ts");
const runtimeNextjsHelperPath = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-nextjs/src/helpers/default-profile-tree.ts",
);
const testProjectDemoThemePath = path.resolve(
	repoRoot,
	"nextjs/src/application/demo/theme.ts",
);
const demoProjectDemoThemePath =
	[
		path.resolve(repoRoot, "../demo/nextjs/src/application/demo/theme.ts"),
		"/workspace-root/demo/nextjs/src/application/demo/theme.ts",
	].find((candidate) => fs.existsSync(candidate)) ??
	path.resolve(repoRoot, "../demo/nextjs/src/application/demo/theme.ts");
const sandboxRoot = path.resolve(os.tmpdir(), "photon-contract-base-kit");

const loadModuleFromRoot = async <T>(root: string, relativePath: string) =>
	import(pathToFileURL(path.join(root, relativePath)).href) as Promise<T>;

const prepareImportSandbox = () => {
	const baseKitRoot = path.join(sandboxRoot, "base-kit");

	fs.rmSync(sandboxRoot, { recursive: true, force: true });
	fs.mkdirSync(sandboxRoot, { recursive: true });
	fs.cpSync(canonicalBaseKitRoot, baseKitRoot, { recursive: true });
	fs.writeFileSync(
		path.join(baseKitRoot, "test-photon-shim.ts"),
		`const siteDesignPresets = [
	{
		id: "aurora-current",
		label: "Aurora Current",
		appearance: "dark",
		description: "Default live preset.",
		recommendedColorSchemeId: "midnight-aqua",
		componentVariants: {
			"marketing-demo/hero-spotlight": "default",
			"marketing-demo/proof-strip": "default",
			"marketing-demo/feature-grid": "default",
			"marketing-demo/media-frame": "default",
			"marketing-demo/media-gallery": "default",
			"marketing-demo/rich-text": "default",
			"marketing-demo/publication-spotlight": "default",
			"marketing-demo/command-center-cta": "default",
		},
	},
	{
		id: "init-landing",
		label: "Init Landing",
		appearance: "light",
		description: "Init landing preset source.",
		componentVariants: {
			"marketing-demo/hero-spotlight": "air",
			"marketing-demo/proof-strip": "air",
			"marketing-demo/feature-grid": "air",
			"marketing-demo/media-frame": "air",
			"marketing-demo/media-gallery": "air",
			"marketing-demo/rich-text": "air",
			"marketing-demo/publication-spotlight": "air",
			"marketing-demo/command-center-cta": "air",
		},
	},
];

export const clonePhotonValue = (value) => structuredClone(value);

export const applyPhotonSiteDesignPreset = (settings, presetId) => ({
	...settings,
	presetId,
});

export const setValueAtPath = (value, dottedPath, nextValue) => {
	const clone = structuredClone(value);
	const segments = dottedPath.split(".");
	let current = clone;
	for (const segment of segments.slice(0, -1)) {
		if (!(segment in current) || current[segment] === null) {
			current[segment] = {};
		}
		current = current[segment];
	}
	current[segments.at(-1)] = nextValue;
	return clone;
};

export const getPhotonSurfaceModeStyle = () => ({});

export const photonSiteDesignPresets = siteDesignPresets;

export const getPhotonSiteDesignPreset = (presetId) =>
	siteDesignPresets.find((preset) => preset.id === presetId) ?? null;
`,
		"utf8",
	);

	for (const relativePath of [
		"documents.ts",
		"runtime-theme.ts",
		"profile-presets/shared.ts",
		"profile-presets/preset-scenarios.ts",
		"themes/index.ts",
		"themes/shared.ts",
		"themes/design-presets.ts",
		"themes/variant-themes.ts",
	]) {
		const filePath = path.join(baseKitRoot, relativePath);
		const shimImportPath =
			relativePath === "documents.ts" || relativePath === "runtime-theme.ts"
				? "./test-photon-shim.ts"
				: "../test-photon-shim.ts";
		const source = fs
			.readFileSync(filePath, "utf8")
			.replaceAll('"@init/photon/server"', `"${shimImportPath}"`)
			.replaceAll('"@init/photon/public"', `"${shimImportPath}"`)
			.replaceAll('"@init/photon"', `"${shimImportPath}"`)
			.replaceAll('"@init/photon/shared"', `"${shimImportPath}"`)
			.replaceAll(
				'"./profile-presets/preset-scenarios"',
				'"./profile-presets/preset-scenarios.ts"',
			)
			.replaceAll('"./themes"', '"./themes/index.ts"')
			.replaceAll('"../themes"', '"../themes/index.ts"');
		fs.writeFileSync(filePath, source, "utf8");
	}

	return { baseKitRoot };
};

const { baseKitRoot: canonicalBaseKitImportRoot } = prepareImportSandbox();

/* package-api-coverage
[
	{
		"importPath": "@init/photon-base-kit/documents",
		"suite": "fast-contracts",
		"mode": "source-contract",
		"behavior": "base kit document factories expose template and profile source behavior",
		"assertions": [
			"marketingDemoDesignTemplates",
			"createMarketingDemoProfileDocumentFromTemplateSource",
			"createMarketingDemoProfileDocumentFromPresetSource"
		]
	}
]
*/

const collectMarketingDemoBlocks = (blocks: Array<Record<string, unknown>>) =>
	blocks.flatMap((block) => [
		...((block.module === "marketing-demo" ? [block] : []) as Array<
			Record<string, unknown>
		>),
		...(
			(block.areas as
				| Array<{ blocks: Array<Record<string, unknown>> }>
				| undefined) ?? []
		).flatMap((area) => collectMarketingDemoBlocks(area.blocks)),
	]);

test("runtime base-kit exposes the canonical template and profile source API surface", async () => {
	const packageDocuments = await import("@init/photon-base-kit/documents");
	const runtimeDocumentsSource = fs.readFileSync(runtimeDocumentsPath, "utf8");
	const canonicalDocumentsSource = fs.readFileSync(
		canonicalDocumentsPath,
		"utf8",
	);
	const runtimeThemesSource = fs.readFileSync(runtimeThemesPath, "utf8");
	const canonicalThemesSource = fs.readFileSync(canonicalThemesPath, "utf8");

	for (const snippet of [
		"marketingDemoDesignTemplates",
		"marketingDemoProfileStarterPresets",
		"createMarketingDemoDesignTemplateDocument",
		"createMarketingDemoProfileDocumentFromTemplateSource",
		"createMarketingDemoProfileDocumentFromPresetSource",
	] as const) {
		assert.match(runtimeDocumentsSource, new RegExp(snippet));
		assert.match(canonicalDocumentsSource, new RegExp(snippet));
	}

	assert.equal(
		typeof packageDocuments.createMarketingDemoProfileDocumentFromPresetSource,
		"function",
	);
	assert.match(runtimeThemesSource, /export \* from "\.\/design-presets";/);
	assert.match(canonicalThemesSource, /export \* from "\.\/design-presets";/);
});

test("immutable template sources are a first-class catalog instead of preset aliases", async () => {
	const {
		marketingDemoDesignTemplates,
		marketingDemoProfileStarterPresets,
		createMarketingDemoDesignTemplateDocument,
		createMarketingDemoProfileDocumentFromTemplateSource,
	} = await loadModuleFromRoot<
		typeof import("../../pkg/npm/photon-foundation/photon-base-kit/src/documents.ts")
	>(canonicalBaseKitImportRoot, "documents.ts");

	const presetIds = new Set(
		marketingDemoProfileStarterPresets.map((preset) => preset.id),
	);

	assert.ok(marketingDemoDesignTemplates.length > 0);
	assert.ok(
		marketingDemoDesignTemplates.every(
			(template) =>
				!presetIds.has(template.id) &&
				typeof template.snapshotRef === "string" &&
				template.snapshotRef.startsWith("marketing-demo-template/"),
		),
	);

	for (const template of marketingDemoDesignTemplates) {
		const templateDocument = createMarketingDemoDesignTemplateDocument(
			template.id,
			"en",
		);
		const profileDocument =
			createMarketingDemoProfileDocumentFromTemplateSource(template.id, "en");
		const marketingDemoBlocks = collectMarketingDemoBlocks(
			templateDocument.blocks as Array<Record<string, unknown>>,
		);

		assert.equal(templateDocument.route, template.previewRoute);
		assert.equal(templateDocument.name, template.label);
		assert.ok(marketingDemoBlocks.length >= 5);
		assert.ok(
			marketingDemoBlocks.every(
				(block) => String(block.module) === "marketing-demo",
			),
		);
		assert.ok(
			templateDocument.blocks.every(
				(block) =>
					block.type !== "site-header-shell" &&
					block.type !== "site-footer-shell",
			),
		);
		assert.equal(profileDocument.route, "/");
		assert.equal(profileDocument.id, "photon-home");
		assert.equal(profileDocument.name, "Photon Showcase");
	}

	assert.throws(
		() =>
			createMarketingDemoDesignTemplateDocument("paper-flow" as never, "en"),
		/Unknown marketing demo design template source: paper-flow/,
	);
	assert.throws(
		() =>
			createMarketingDemoProfileDocumentFromTemplateSource(
				"init-landing" as never,
				"en",
			),
		/Unknown marketing demo design template source: init-landing/,
	);
});

test("preset sources create editable home-profile starters without injecting shell blocks", async () => {
	const [
		{
			createMarketingDemoDocument,
			createMarketingDemoProfileDocumentFromPresetSource,
			marketingDemoProfileStarterPresets,
		},
		{ createPhotonStarterProfileTree },
	] = await Promise.all([
		loadModuleFromRoot<
			typeof import("../../pkg/npm/photon-foundation/photon-base-kit/src/documents.ts")
		>(canonicalBaseKitImportRoot, "documents.ts"),
		import(pathToFileURL(runtimeNextjsHelperPath).href) as Promise<
			typeof import("/hostfs/home/user/ws/apps/photon/nextjs/node_modules/@init/photon-nextjs/src/helpers/default-profile-tree.ts")
		>,
	]);

	const baseDocument = createMarketingDemoDocument("en");

	for (const preset of marketingDemoProfileStarterPresets) {
		const presetProfileDocument =
			createMarketingDemoProfileDocumentFromPresetSource(preset.id, "en");
		const starterTree = createPhotonStarterProfileTree("en", {
			type: "preset",
			sourceId: preset.id,
		});
		const starterDocument = starterTree.pages.home.document;

		assert.equal(presetProfileDocument.route, baseDocument.route);
		assert.equal(presetProfileDocument.id, baseDocument.id);
		assert.equal(starterDocument.route, baseDocument.route);
		assert.deepEqual(starterDocument.blocks, presetProfileDocument.blocks);
		assert.ok(
			presetProfileDocument.blocks.every(
				(block) =>
					block.type !== "site-header-shell" &&
					block.type !== "site-footer-shell",
			),
		);
	}

	const fallbackTemplateTree = createPhotonStarterProfileTree("en", {
		type: "template",
		sourceId: "unknown",
	});
	assert.equal(fallbackTemplateTree.pages.home.settings.page.path, "/");
	assert.equal(fallbackTemplateTree.pages.home.document.id, "photon-home");
});

test("nextjs starter profile helper delegates to the packaged base-kit", () => {
	const source = fs.readFileSync(runtimeNextjsHelperPath, "utf8");

	assert.match(source, /createPhotonStarterProfileTree =/);
	assert.match(source, /createBaseStarterProfileTree/);
	assert.match(source, /createBaseFallbackResolvedPage/);
	assert.match(source, /from "@init\/photon-base-kit"/);
	// Marketing copy / phones / WhatsApp must not live in the adapter package.
	assert.doesNotMatch(source, /WhatsApp|wa\.me|hello@example|Photon Showcase/);
	assert.doesNotMatch(source, /state\/demo-document/);
	// The duck-typed optional indexer is gone: createBaseStarterProfileTree is
	// imported as a typed named export.
	assert.doesNotMatch(source, /createBaseStarterProfileTree\?/);
	assert.doesNotMatch(source, /"createBaseStarterProfileTree" in/);
});

test("project demo design preserves the package init landing preset and layers app-only callout variants", async () => {
	const [
		{ applyPhotonSiteDesignPreset },
		{ PROJECT_DEMO_BLOCK_VARIANT_KEY, createProjectDemoSiteDesign },
	] = await Promise.all([
		import("@init/photon/server"),
		import(pathToFileURL(testProjectDemoThemePath).href) as Promise<
			typeof import("../src/application/demo/theme")
		>,
	]);
	const initLandingDesign = applyPhotonSiteDesignPreset({}, "init-landing");
	const projectDesign = createProjectDemoSiteDesign();

	assert.equal(projectDesign.presetId, "init-landing");
	assert.equal(projectDesign.colorSchemeId, initLandingDesign.colorSchemeId);
	assert.equal(projectDesign.backgroundColor, initLandingDesign.backgroundColor);
	assert.equal(projectDesign.siteMaxWidth, initLandingDesign.siteMaxWidth);

	for (const [variantKey, variantValue] of Object.entries(
		initLandingDesign.componentVariants,
	)) {
		assert.equal(projectDesign.componentVariants[variantKey], variantValue);
	}

	assert.equal(
		projectDesign.componentVariants["project-story-callout"],
		"peach",
	);
	assert.equal(
		projectDesign.componentVariants[PROJECT_DEMO_BLOCK_VARIANT_KEY],
		"peach",
	);

	for (const themePath of [
		testProjectDemoThemePath,
		demoProjectDemoThemePath,
	]) {
		const source = fs.readFileSync(themePath, "utf8");

		assert.match(source, /applyPhotonSiteDesignPreset/);
		assert.match(source, /applyPhotonSiteDesignPreset\(\{\}, "init-landing"\)/);
		assert.match(source, /\.\.\.initLandingDesign\.componentVariants/);
	}
});
