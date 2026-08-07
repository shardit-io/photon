import assert from "node:assert/strict";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import test from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";
import { resolveSourcePath } from "./support/source-paths";

const repoRoot = path.resolve(
	path.dirname(fileURLToPath(import.meta.url)),
	"../..",
);
const canonicalPhotonRoot = path.resolve(
	resolveSourcePath("pkg/npm/photon-foundation/photon/src"),
);
const canonicalBaseKitRoot = path.resolve(
	resolveSourcePath(
		"pkg/npm/photon-foundation/photon-base-kit/src",
	),
);
const runtimePhotonRoot = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon/src",
);
const runtimeBaseKitRoot = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-base-kit/src",
);
const runtimePresetsModulePath = path.join(
	runtimePhotonRoot,
	"modules/system/site/site-design-presets.ts",
);
const sandboxRoot = path.resolve(
	os.tmpdir(),
	"photon-contract-preset-runtime",
);

const prepareImportSandbox = () => {
	const photonRoot = path.join(sandboxRoot, "photon");
	const baseKitRoot = path.join(sandboxRoot, "base-kit");

	fs.rmSync(sandboxRoot, { recursive: true, force: true });
	fs.mkdirSync(sandboxRoot, { recursive: true });
	fs.cpSync(runtimePhotonRoot, photonRoot, { recursive: true });
	fs.cpSync(canonicalBaseKitRoot, baseKitRoot, { recursive: true });
	fs.writeFileSync(
		path.join(baseKitRoot, "test-photon-shim.ts"),
		`import { photonSiteDesignPresets } from "../photon/modules/system/site/site-design-presets.ts";

export const clonePhotonValue = (value) => structuredClone(value);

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

export { photonSiteDesignPresets };

export const getPhotonSiteDesignPreset = (presetId) =>
	photonSiteDesignPresets.find((preset) => preset.id === presetId) ?? null;
`,
		"utf8",
	);

	for (const relativePath of [
		"documents.ts",
		"profile-presets/shared.ts",
		"profile-presets/preset-scenarios.ts",
		"themes/index.ts",
		"themes/shared.ts",
		"themes/design-presets.ts",
		"themes/variant-themes.ts",
	]) {
		const filePath = path.join(baseKitRoot, relativePath);
		const shimImportPath =
			relativePath === "documents.ts"
				? "./test-photon-shim.ts"
				: "../test-photon-shim.ts";
		const source = fs
			.readFileSync(filePath, "utf8")
			.replaceAll(
				'"@init/photon/server"',
				`"${shimImportPath}"`,
			)
			.replaceAll('"@init/photon"', `"${shimImportPath}"`)
			.replaceAll(
				'"./profile-presets/preset-scenarios"',
				'"./profile-presets/preset-scenarios.ts"',
			)
			.replaceAll('"./themes"', '"./themes/index.ts"')
			.replaceAll('"../themes"', '"../themes/index.ts"');
		fs.writeFileSync(filePath, source, "utf8");
	}

	const helperPath = path.join(photonRoot, "helpers/site-design.ts");
	fs.writeFileSync(
		helperPath,
		fs
			.readFileSync(helperPath, "utf8")
			.replace('"../types"', '"../types.ts"')
			.replace(
				'"../modules/system/site/site-design-presets"',
				'"../modules/system/site/site-design-presets.ts"',
			)
			.replace(
				'"../modules/system/site/site-color-schemes"',
				'"../modules/system/site/site-color-schemes.ts"',
			),
		"utf8",
	);

	for (const relativePath of [
		"modules/system/site/site-design-presets.ts",
		"modules/system/site/site-color-schemes.ts",
	]) {
		const filePath = path.join(photonRoot, relativePath);
		fs.writeFileSync(
			filePath,
			fs
				.readFileSync(filePath, "utf8")
				.replace('"../../../types"', '"../../../types.ts"'),
			"utf8",
		);
	}

	return { photonRoot, baseKitRoot };
};

const {
	photonRoot: importableRuntimePhotonRoot,
	baseKitRoot: importableBaseKitRoot,
} = prepareImportSandbox();

const loadModule = async <T>(filePath: string) =>
	import(pathToFileURL(filePath).href) as Promise<T>;

const collectMarketingDemoBlocks = (
	blocks: Array<{
		module?: string;
		type?: string;
		props?: Record<string, unknown>;
		areas?: Array<{
			blocks: Array<{
				module?: string;
				type?: string;
				props?: Record<string, unknown>;
			}>;
		}>;
	}>,
) =>
	blocks.flatMap((block) => [
		...(block.module === "marketing-demo" ? [block] : []),
		...((block.areas ?? []).flatMap((area) =>
			collectMarketingDemoBlocks(area.blocks),
		) ?? []),
	]);

test("runtime preset-related sources mirror the canonical foundation files", () => {
	for (const [runtimeRoot, canonicalRoot, relativePath] of [
		[
			runtimePhotonRoot,
			canonicalPhotonRoot,
			"helpers/site-design.ts",
		],
		[
			runtimePhotonRoot,
			canonicalPhotonRoot,
			"modules/system/site/site-design-presets.ts",
		],
		[
			runtimePhotonRoot,
			canonicalPhotonRoot,
			"modules/system/site/site-design-settings-panel.tsx",
		],
		[
			runtimePhotonRoot,
			canonicalPhotonRoot,
			"studio/page-settings-surface/page-settings-surface.tsx",
		],
		[
			runtimePhotonRoot,
			canonicalPhotonRoot,
			"components/ui/dialog/dialog-content.tsx",
		],
		[
			runtimePhotonRoot,
			canonicalPhotonRoot,
			"studio/editor-dock/editor-page-browser.tsx",
		],
		[
			runtimePhotonRoot,
			canonicalPhotonRoot,
			"studio/inspector-panel/json-field-editor.tsx",
		],
		[
			runtimePhotonRoot,
			canonicalPhotonRoot,
			"studio/shared/status-chip.tsx",
		],
		[runtimeBaseKitRoot, canonicalBaseKitRoot, "themes/index.ts"],
		[runtimeBaseKitRoot, canonicalBaseKitRoot, "documents.ts"],
	] as const) {
		assert.equal(
			fs.readFileSync(path.join(runtimeRoot, relativePath), "utf8"),
			fs.readFileSync(path.join(canonicalRoot, relativePath), "utf8"),
			relativePath,
		);
	}
});

test("runtime preset settings panel reflects profile-source summary and advanced token editing", () => {
	const panelSource = fs.readFileSync(
		path.join(
			runtimePhotonRoot,
			"modules/system/site/site-design-settings-panel.tsx",
		),
		"utf8",
	);

	assert.match(panelSource, /data-testid="photon-design-profile-source-summary"/);
	assert.match(panelSource, /data-testid="photon-design-source-preset"/);
	assert.match(panelSource, /data-testid="photon-design-source-color-scheme"/);
	assert.match(panelSource, /data-testid="photon-design-manual-tokens"/);
	assert.match(panelSource, /Profile source/);
	assert.match(
		panelSource,
		/"photon\.system\.design\.profileSource\.sectionDescription"/,
	);
});

test("preset registry includes the frameless init landing preset and base-kit variant mappings", () => {
	const presetSource = fs.readFileSync(runtimePresetsModulePath, "utf8");

	assert.doesNotMatch(presetSource, /id: "paper-flow"/);
	assert.match(presetSource, /id: "init-landing"/);
});

test("preset helper applies the preset variant family at runtime", async () => {
	const [
		{ applyPhotonSiteDesignPreset },
		{ photonSiteDesignPresets },
	] = await Promise.all([
		loadModule<
			typeof import("/hostfs/home/user/ws/apps/photon/nextjs/node_modules/@init/photon/src/helpers/site-design.ts")
		>(path.join(importableRuntimePhotonRoot, "helpers/site-design.ts")),
		loadModule<
			typeof import("/hostfs/home/user/ws/apps/photon/nextjs/node_modules/@init/photon/src/modules/system/site/site-design-presets.ts")
		>(
			path.join(
				importableRuntimePhotonRoot,
				"modules/system/site/site-design-presets.ts",
			),
		),
	]);
	const initLanding = photonSiteDesignPresets.find(
		(preset) => preset.id === "init-landing",
	);
	const appliedInitLanding = applyPhotonSiteDesignPreset(
		{
			presetId: "aurora-current",
			componentVariants: {
				"marketing-demo/hero-spotlight": "default",
				customWidget: "bespoke",
			},
		},
		"init-landing",
	);

	assert.equal(initLanding?.recommendedColorSchemeId, undefined);
	assert.equal(appliedInitLanding.presetId, "init-landing");
	assert.equal(appliedInitLanding.colorSchemeId, "midnight-aqua");
	assert.equal(
		appliedInitLanding.componentVariants["marketing-demo/media-gallery"],
		"air",
	);
	assert.equal(appliedInitLanding.componentVariants.customWidget, "bespoke");
});

test("settings surface guidance reflects profile-source, advanced design, and locale tabs", () => {
	const source = fs.readFileSync(
		path.join(
			runtimePhotonRoot,
			"studio/page-settings-surface/page-settings-surface.tsx",
		),
		"utf8",
	);

	assert.match(source, /Design sources now belong to website profiles/);
	assert.match(
		source,
		/use Design to inspect the current profile source, Advanced Design to edit stored runtime tokens, and Locales to manage public\/admin locale exposure/i,
	);
	assert.match(source, /key: "advanced-design"/);
	assert.match(source, /key: "locales"/);
	assert.match(source, /siteWorkspaceSubtab/);
	assert.match(source, /data-testid="photon-page-settings-surface"/);
	assert.match(source, /data-testid=\{`photon-settings-tab-\$\{tab\.key\}`\}/);
});

test("preset sources stay profile-centric and template factories reject preset ids", async () => {
	const [
		{
			createMarketingDemoProfileDocumentFromPresetSource,
			createMarketingDemoDesignTemplateDocument,
		},
		{ resolveMarketingDemoBlockVariant },
	] = await Promise.all([
		loadModule<
			typeof import("/hostfs/home/user/ws/apps/photon/nextjs/node_modules/@init/photon-base-kit/src/documents.ts")
		>(path.join(runtimeBaseKitRoot, "documents.ts")),
		loadModule<
			typeof import("/hostfs/home/user/ws/apps/photon/nextjs/node_modules/@init/photon-base-kit/src/themes/index.ts")
		>(path.join(runtimeBaseKitRoot, "themes/index.ts")),
	]);

	for (const [presetId, expectedVariant, expectedDocumentVariant] of [
		["init-landing", "air", "default"],
	] as const) {
		assert.equal(
			resolveMarketingDemoBlockVariant({
				blockType: "hero-spotlight",
				siteDesign: { presetId },
			}),
			expectedVariant,
		);

		const document =
			createMarketingDemoProfileDocumentFromPresetSource(presetId);
		const marketingDemoBlocks = collectMarketingDemoBlocks(
			document.blocks as Array<{
				module?: string;
				type?: string;
				props?: Record<string, unknown>;
				areas?: Array<{
					blocks: Array<{
						module?: string;
						type?: string;
						props?: Record<string, unknown>;
					}>;
				}>;
			}>,
		);

		assert.ok(marketingDemoBlocks.length >= 5);
		assert.ok(
			marketingDemoBlocks.every((block) => block.module === "marketing-demo"),
		);
		assert.ok(
			marketingDemoBlocks.every(
				(block) =>
					typeof block.props === "object" &&
					block.props !== null &&
					(block.props as Record<string, unknown>).variant ===
						expectedDocumentVariant,
			),
		);
		assert.ok(
			document.blocks.every(
				(block) =>
					block.type !== "site-header-shell" &&
					block.type !== "site-footer-shell",
			),
		);
	}

	assert.throws(
		() => createMarketingDemoDesignTemplateDocument("paper-flow" as never),
		/Unknown marketing demo design template source: paper-flow/,
	);
});

test("preset documents derive variants from the packaged variant map pipeline", async () => {
	const source = fs.readFileSync(
		path.join(importableBaseKitRoot, "documents.ts"),
		"utf8",
	);

	assert.match(source, /const applyMarketingDemoVariantMapToBlocks =/);
	assert.match(source, /const resolveMarketingDemoBaseDocument =/);
	assert.match(
		source,
		/variant:\s*\n?\s*\(componentVariants\[nextBlock\.type\]/,
	);
});
