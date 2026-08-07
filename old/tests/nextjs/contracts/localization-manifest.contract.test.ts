import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import test from "node:test";
import { pathToFileURL } from "node:url";
import { resolveSourcePath } from "./support/source-paths";

const npmEntrypoint = process.env.npm_execpath;

const runNpm = (
	args: string[],
	options: Parameters<typeof execFileSync>[2] = {},
) =>
	npmEntrypoint
		? execFileSync(process.execPath, [npmEntrypoint, ...args], options)
		: execFileSync("npm", args, options);

const installPackageDependencies = (packageDir: string) => {
	runNpm(["install", "--frozen-lockfile"], {
		cwd: packageDir,
		env: {
			...process.env,
			PATH: [
				path.join(packageDir, "node_modules/.bin"),
				path.resolve(process.cwd(), "node_modules/.bin"),
				process.env.PATH ?? "",
			].join(path.delimiter),
		},
		encoding: "utf8",
		stdio: "pipe",
	});
};

const prepareLocalizationPackages = () => {
	const stagedRepoRoot = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-localization-contract-"),
	);
	const stagedPackageRoot = path.join(stagedRepoRoot, "pkg/npm");
	const photonPackageDir = path.join(
		stagedPackageRoot,
		"photon-foundation/photon",
	);
	const baseKitPackageDir = path.join(
		stagedPackageRoot,
		"photon-foundation/photon-base-kit",
	);
	const uiPackageDir = path.join(stagedPackageRoot, "ui-foundation/ui");

	fs.mkdirSync(path.dirname(stagedPackageRoot), { recursive: true });
	fs.cpSync(resolveSourcePath("pkg/npm"), stagedPackageRoot, {
		filter: (source) =>
			path.basename(source) !== "node_modules" &&
			!source.includes(`${path.sep}node_modules${path.sep}`),
		recursive: true,
	});

	installPackageDependencies(photonPackageDir);
	installPackageDependencies(uiPackageDir);
	installPackageDependencies(baseKitPackageDir);

	return {
		stagedRepoRoot,
		photonIndexUrl: pathToFileURL(path.join(photonPackageDir, "src/index.ts"))
			.href,
		baseKitModuleUrl: pathToFileURL(
			path.join(baseKitPackageDir, "src/module.tsx"),
		).href,
	};
};

test("php localization manifest stays in sync with ts photon schemas", async () => {
	const { baseKitModuleUrl, photonIndexUrl, stagedRepoRoot } =
		prepareLocalizationPackages();

	try {
		const { createPhotonLocalizationManifest, photonSystemModule } =
			await import(photonIndexUrl);
		const { marketingPhotonModule } = await import(baseKitModuleUrl);
		const generatedManifest = createPhotonLocalizationManifest([
			photonSystemModule,
			marketingPhotonModule,
		]);
		const storedManifest = JSON.parse(
			fs.readFileSync(
				resolveSourcePath(
					"pkg/php/photon-foundation/photon/resources/photon-localization-manifest.json",
				),
				"utf8",
			),
		);

		assert.deepEqual(storedManifest, generatedManifest);
	} finally {
		fs.rmSync(stagedRepoRoot, { force: true, recursive: true });
	}
});
