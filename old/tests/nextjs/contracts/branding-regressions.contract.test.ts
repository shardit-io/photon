import assert from "node:assert/strict";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import test from "node:test";
import {
	nextRoot,
	packageRoot,
	phpPackageRoot,
	repoRoot,
} from "./support/package-source-discovery";

const resolveProjectRoot = () => {
	const candidates = [
		process.env.PROJECT_ROOT,
		process.env.WORKSPACE_ROOT,
		"/workspace-root",
		path.resolve(repoRoot, ".."),
	].filter((candidate): candidate is string => Boolean(candidate));

	for (const candidate of candidates) {
		if (
			fs.existsSync(path.join(candidate, "demo/nextjs")) &&
			fs.existsSync(path.join(candidate, "demo/laravel"))
		) {
			return candidate;
		}
	}

	throw new Error(
		[
			"Branding regression contracts require the project root so demo source can be scanned.",
			"Set PROJECT_ROOT or WORKSPACE_ROOT, or mount the project root at /workspace-root when running contracts in Docker.",
		].join(" "),
	);
};

const projectRoot = resolveProjectRoot();

const relativeScanPath = (file: string) => {
	const relativeToTests = path.relative(repoRoot, file);

	if (!relativeToTests.startsWith("..")) {
		return path.join("tests", relativeToTests).split(path.sep).join("/");
	}

	return path.relative(projectRoot, file).split(path.sep).join("/");
};

const legacyBrandTerms = [
	{
		label: "legacy project slug",
		pattern: new RegExp(["website", "builder"].join("-"), "i"),
	},
	{
		label: "legacy PascalCase runtime name",
		pattern: new RegExp(["Website", "Builder"].join("")),
	},
	{
		label: "legacy npm scope",
		pattern: new RegExp(
			`@${["init", "modules"].join("-").replace("-", "\\-")}`,
		),
	},
	{
		label: "legacy package prefix",
		pattern: new RegExp(["init", "modules"].join("\\-")),
	},
	{
		label: "legacy short alias",
		pattern: new RegExp(`\\b${["w", "b"].join("")}\\b`),
	},
] as const;

const sourceExtensions = new Set([
	".cjs",
	".css",
	".env",
	".js",
	".jsx",
	".json",
	".md",
	".mjs",
	".php",
	".sh",
	".toml",
	".ts",
	".tsx",
	".yaml",
	".yml",
]);

const ignoredPathParts = new Set([
	".git",
	".next",
	".pkg-work",
	".pnpm-store",
	".agents",
	"coverage",
	"dist",
	"node_modules",
	"prompts",
	"storybook-static",
	"storage",
	"vendor",
]);

const isIgnoredFile = (file: string) => {
	const relative = path.relative(projectRoot, file).split(path.sep);

	if (relative.some((part) => ignoredPathParts.has(part))) {
		return true;
	}

	if (
		file ===
		path.resolve(nextRoot, "contracts/branding-regressions.contract.test.ts")
	) {
		return true;
	}

	if (file.includes(`${path.sep}public${path.sep}js${path.sep}`)) {
		return true;
	}

	if (file.includes(`${path.sep}public${path.sep}build${path.sep}`)) {
		return true;
	}

	if (
		file.endsWith("_ide_helper.php") ||
		file.endsWith("_ide_helper_models.php")
	) {
		return true;
	}

	if (
		file.endsWith("pnpm-lock.yaml") ||
		file.endsWith("package-lock.json") ||
		file.endsWith("composer.lock") ||
		file.endsWith("tsconfig.tsbuildinfo")
	) {
		return true;
	}

	return !sourceExtensions.has(path.extname(file));
};

const scanRoots = () =>
	[
		repoRoot,
		packageRoot,
		phpPackageRoot,
		path.resolve(projectRoot, "demo/nextjs"),
		path.resolve(projectRoot, "demo/laravel"),
	]
		.filter((root, index, roots) => roots.indexOf(root) === index)
		.filter((root) => fs.existsSync(root));

const walkBrandingSourceFiles = (
	root: string,
	options: { skipPackageMirror?: boolean } = {},
) => {
	const files: string[] = [];

	for (const entry of fs.readdirSync(root, { withFileTypes: true })) {
		if (
			entry.isDirectory() &&
			(ignoredPathParts.has(entry.name) ||
				(options.skipPackageMirror && entry.name === "pkg"))
		) {
			continue;
		}

		const absolute = path.join(root, entry.name);

		if (entry.isDirectory()) {
			files.push(...walkBrandingSourceFiles(absolute));
			continue;
		}

		files.push(absolute);
	}

	return files;
};

const scannedSourceFiles = () =>
	scanRoots()
		.flatMap((root) =>
			walkBrandingSourceFiles(root, { skipPackageMirror: root === repoRoot }),
		)
		.filter((file) => !isIgnoredFile(file));

test("branding scanner prunes ignored cache directories during traversal", () => {
	const fixtureRoot = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-branding-prune-"),
	);

	try {
		fs.mkdirSync(path.join(fixtureRoot, ".pnpm-store"), { recursive: true });
		fs.mkdirSync(path.join(fixtureRoot, ".pkg-work"), { recursive: true });
		fs.mkdirSync(path.join(fixtureRoot, "src"), { recursive: true });
		fs.writeFileSync(
			path.join(fixtureRoot, ".pnpm-store", "legacy.js"),
			["website", "builder"].join("-"),
		);
		fs.writeFileSync(
			path.join(fixtureRoot, ".pkg-work", "legacy.js"),
			["Website", "Builder"].join(""),
		);
		fs.writeFileSync(path.join(fixtureRoot, "src", "current.js"), "Photon");

		assert.deepEqual(
			walkBrandingSourceFiles(fixtureRoot).map((file) =>
				path.relative(fixtureRoot, file).split(path.sep).join("/"),
			),
			["src/current.js"],
		);
	} finally {
		fs.rmSync(fixtureRoot, { force: true, recursive: true });
	}
});

test("branding scanner includes first-party JavaScript source and config", () => {
	const scannedFiles = new Set(
		scannedSourceFiles().map((file) => relativeScanPath(file)),
	);

	for (const expectedPath of [
		"tests/laravel/resources/js/app.js",
		"tests/laravel/vite.config.js",
		"demo/laravel/resources/js/app.js",
		"demo/laravel/vite.config.js",
	]) {
		assert.ok(
			scannedFiles.has(expectedPath),
			`${expectedPath} must be included in the branding scan`,
		);
	}
});

test("source and test harness use current Photon/init branding only", () => {
	const findings = scannedSourceFiles().flatMap((file) => {
		const source = fs.readFileSync(file, "utf8");

		return legacyBrandTerms
			.filter(({ pattern }) => pattern.test(source))
			.map(({ label }) => `${relativeScanPath(file)}: ${label}`);
	});

	assert.deepEqual(
		findings,
		[],
		"Legacy branding must not reappear in test, app, or package source.",
	);
});
