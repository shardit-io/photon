import fs from "node:fs";
import path from "node:path";
import { expect, test } from "@playwright/test";

const repoRoot = path.resolve(process.cwd(), "..");
const canonicalPhotonRoot = path.resolve(
	repoRoot,
	"pkg/npm/photon-foundation/photon/src",
);
const canonicalDemoKitRoot = path.resolve(
	repoRoot,
	"pkg/npm/photon-foundation/photon-base-kit/src",
);
const runtimePhotonRoot = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon/src",
);
const runtimeDemoKitRoot = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-base-kit/src",
);
const panelSourcePath = path.join(
	runtimePhotonRoot,
	"modules/system/site/site-design-settings-panel.tsx",
);
const pageSettingsSurfaceSourcePath = path.join(
	runtimePhotonRoot,
	"studio/page-settings-surface/page-settings-surface.tsx",
);
const presetSourcePath = path.join(
	runtimePhotonRoot,
	"modules/system/site/site-design-presets.ts",
);
const demoThemesSourcePath = path.join(runtimeDemoKitRoot, "themes/index.ts");
const demoDocumentsSourcePath = path.join(runtimeDemoKitRoot, "documents.ts");

test("runtime preset-related sources stay synced with the canonical foundation packages", () => {
	for (const [runtimeRoot, canonicalRoot, relativePath] of [
		[runtimePhotonRoot, canonicalPhotonRoot, "helpers/site-design.ts"],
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
		[runtimePhotonRoot, canonicalPhotonRoot, "studio/shared/status-chip.tsx"],
		[runtimeDemoKitRoot, canonicalDemoKitRoot, "themes/index.ts"],
		[runtimeDemoKitRoot, canonicalDemoKitRoot, "documents.ts"],
	] as const) {
		expect(fs.readFileSync(path.join(runtimeRoot, relativePath), "utf8")).toBe(
			fs.readFileSync(path.join(canonicalRoot, relativePath), "utf8"),
		);
	}
});

test("preset panel keeps stable selectors in the shipped runtime source", () => {
	const panelSource = fs.readFileSync(panelSourcePath, "utf8");

	expect(panelSource).toContain('data-testid="photon-design-current-setup"');
	expect(panelSource).toContain('data-testid="photon-design-current-preset"');
	expect(panelSource).toContain(
		'data-testid="photon-design-current-color-scheme"',
	);
	expect(panelSource).toContain('data-testid="photon-design-presets"');
	expect(panelSource).toContain('data-testid="photon-color-schemes"');
	expect(panelSource).toContain('data-testid="photon-design-manual-tokens"');
	expect(panelSource).toContain(
		"data-testid={`photon-design-preset-${preset.id}`}",
	);
	expect(panelSource).toContain(
		"data-testid={`photon-color-scheme-${colorScheme.id}`}",
	);
	expect(panelSource).toContain("resolveCurrentSetupStatus");
	expect(panelSource).toContain(
		'"photon.system.design.currentSetup.customBadge"',
	);
});

test("preset registry exposes aurora current and init landing base presets", () => {
	const presetSource = fs.readFileSync(presetSourcePath, "utf8");
	const demoThemesSource = fs.readFileSync(demoThemesSourcePath, "utf8");
	const demoDocumentsSource = fs.readFileSync(demoDocumentsSourcePath, "utf8");

	expect(presetSource).not.toContain('id: "paper-flow"');
	expect(presetSource).toContain('id: "init-landing"');
	expect(presetSource).toContain('label: "Init Landing"');
	expect(demoThemesSource).not.toContain('"paper-flow": "air"');
	expect(demoThemesSource).toContain('"init-landing": "air"');
	expect(demoThemesSource).toContain('"air"');
	expect(demoDocumentsSource).not.toContain('"paper-flow-template"');
	expect(demoDocumentsSource).toContain('"init-landing-template"');
	expect(demoDocumentsSource).toContain('route: "/template/init-landing"');
	expect(demoDocumentsSource).toContain(
		"blocks: applyMarketingDemoVariantMapToBlocks(",
	);
});

test("settings surface guidance reflects full presets with auto-paired color schemes", () => {
	const source = fs.readFileSync(pageSettingsSurfaceSourcePath, "utf8");

	expect(source).toContain("Apply complete presets");
	expect(source).toMatch(
		/Apply complete presets.*(paired color schemes|paired palette)/,
	);
	expect(source).toContain('data-testid="photon-page-settings-surface"');
	expect(source).toContain("data-testid={`photon-settings-tab-${tab.key}`}");
});
