import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";

const read = (relativePath: string) =>
	fs.readFileSync(path.resolve(process.cwd(), relativePath), "utf8");

test("storybook is configured for package visual regression coverage", () => {
	const main = read(".storybook/main.ts");
	const story = read("stories/package-visual-regressions.stories.tsx");
	const uiPackageJson = JSON.parse(
		read("pkg/npm/ui-foundation/ui/package.json"),
	) as {
		scripts: Record<string, string>;
		devDependencies: Record<string, string>;
	};
	const baseKitPackageJson = JSON.parse(
		read("pkg/npm/photon-foundation/photon-base-kit/package.json"),
	) as {
		scripts: Record<string, string>;
		devDependencies: Record<string, string>;
	};
	const uiStory = read(
		"pkg/npm/ui-foundation/ui/src/package-visual-regressions.stories.tsx",
	);
	const baseKitStory = read(
		"pkg/npm/photon-foundation/photon-base-kit/src/package-visual-regressions.stories.tsx",
	);
	const uiStorybookMain = read("pkg/npm/ui-foundation/ui/.storybook/main.ts");
	const baseKitStorybookMain = read(
		"pkg/npm/photon-foundation/photon-base-kit/.storybook/main.ts",
	);
	const mirrorScript = read("scripts/setup-package-mirrors.sh");
	const preview = read(".storybook/preview.tsx");
	const visualSpec = read(
		"tests-storybook-visual/package-visual-matrix.spec.ts",
	);
	const storybookCli = read("scripts/run-storybook-cli.mjs");
	const visualRunner = read("scripts/run-storybook-visual-tests.mjs");
	const packageJson = JSON.parse(read("package.json")) as {
		scripts: Record<string, string>;
		devDependencies: Record<string, string>;
	};

	assert.match(main, /@storybook\/nextjs-vite/);
	assert.match(main, /@storybook\/addon-a11y/);
	assert.match(main, /@storybook\/addon-vitest/);
	assert.match(main, /ui-foundation\/ui\/src\/\*\*\/\*\.stories/);
	assert.match(main, /photon-base-kit\/src\/\*\*\/\*\.stories/);
	assert.match(packageJson.scripts.storybook, /run-storybook-cli\.mjs dev/);
	assert.match(
		packageJson.scripts["build-storybook"],
		/run-storybook-cli\.mjs build/,
	);
	assert.match(packageJson.scripts["test-storybook"], /test-storybook/);
	assert.match(packageJson.scripts["test:storybook:visual"], /build-storybook/);
	assert.match(
		packageJson.scripts["test:storybook:visual"],
		/run-storybook-visual-tests/,
	);
	assert.match(packageJson.scripts["test:acceptance"], /run-acceptance\.sh/);
	assert.ok(packageJson.devDependencies["@storybook/nextjs-vite"]);
	assert.ok(packageJson.devDependencies["@storybook/test-runner"]);
	assert.match(preview, /test:\s*"error"/);
	assert.match(story, /@init\/ui/);
	assert.match(story, /@init\/photon-base-kit/);
	assert.match(story, /marketingDemoDesignPresets\.map/);
	assert.match(story, /data-testid=\{`theme-\$\{preset\.id\}`\}/);
	assert.match(uiStorybookMain, /@storybook\/react-vite/);
	assert.match(baseKitStorybookMain, /@storybook\/react-vite/);
	assert.match(uiStory, /UiPrimitiveMatrix/);
	assert.match(uiStory, /data-testid=\{`ui-package-theme-\$\{theme\.id\}`\}/);
	assert.match(baseKitStory, /BaseKitThemeMatrix/);
	assert.match(
		baseKitStory,
		/data-testid=\{`base-kit-package-theme-\$\{preset\.id\}`\}/,
	);
	for (const packageJson of [uiPackageJson, baseKitPackageJson]) {
		assert.match(packageJson.scripts.storybook, /storybook dev/);
		assert.match(packageJson.scripts["build-storybook"], /storybook build/);
		assert.match(packageJson.scripts["test-storybook"], /test-storybook/);
		assert.ok(packageJson.devDependencies["@storybook/react-vite"]);
		assert.ok(packageJson.devDependencies["@storybook/test-runner"]);
	}
	assert.match(visualSpec, /page\.screenshot/);
	assert.match(visualSpec, /marketingDemoDesignPresets\.length/);
	assert.match(visualSpec, /getByRole\("tab"/);
	assert.match(visualSpec, /packages-ui-visual-matrix--themes/);
	assert.match(visualSpec, /packages-photon-base-kit-visual-matrix--themes/);
	assert.match(storybookCli, /resolveStorybookPackage/);
	assert.match(storybookCli, /node_modules\/\.pnpm/);
	assert.match(visualRunner, /createServer/);
	assert.match(visualRunner, /playwright\.storybook\.config\.ts/);
	assert.match(mirrorScript, /NPM_PKG_DIR/);
	assert.match(mirrorScript, /ln -sfn "\$package_root" "\$link_path"/);
	assert.doesNotMatch(mirrorScript, /\.pkg-work/);
	assert.doesNotMatch(mirrorScript, /rsync -a --delete/);
	assert.doesNotMatch(mirrorScript, /apply-package-overlays/);
});
