import assert from "node:assert/strict";
import crypto from "node:crypto";
import fs from "node:fs";
import path from "node:path";

const resolveHostfsPath = (candidate: string) => {
	if (fs.existsSync(candidate)) {
		return candidate;
	}

	if (path.isAbsolute(candidate) && !candidate.startsWith("/hostfs/")) {
		const hostfsCandidate = path.join("/hostfs", candidate);

		if (fs.existsSync(hostfsCandidate)) {
			return hostfsCandidate;
		}
	}

	return candidate;
};

const resolveRepositoryRoot = () => {
	const cwd = process.cwd();

	if (fs.existsSync(path.join(cwd, "nextjs/contracts"))) {
		return cwd;
	}

	return path.resolve(cwd, "..");
};

const resolveNextRoot = () => {
	const cwd = process.cwd();

	if (fs.existsSync(path.join(cwd, "contracts"))) {
		return cwd;
	}

	const nestedNextRoot = path.join(repoRoot, "tests/nextjs");

	return fs.existsSync(path.join(nestedNextRoot, "contracts"))
		? nestedNextRoot
		: cwd;
};

const resolvePackageWorkspaceRoot = () => {
	const configuredRoot =
		process.env.PACKAGE_ROOT?.trim() ??
		process.env.RX_PKG_ROOT?.trim() ??
		process.env.PACKAGE_SOURCE_ROOT?.trim() ??
		process.env.HOST_PACKAGE_ROOT?.trim();

	if (configuredRoot) {
		return resolveHostfsPath(path.resolve(configuredRoot));
	}

	const workspacePackageRoot = path.join(repoRoot, "pkg");

	try {
		const linkTarget = fs.readlinkSync(workspacePackageRoot);
		const resolvedLinkTarget = path.isAbsolute(linkTarget)
			? linkTarget
			: path.resolve(path.dirname(workspacePackageRoot), linkTarget);

		return resolveHostfsPath(resolvedLinkTarget);
	} catch {
		const directPackageRoot = resolveHostfsPath(workspacePackageRoot);

		if (fs.existsSync(directPackageRoot)) {
			return directPackageRoot;
		}

		return resolveHostfsPath(path.resolve(repoRoot, "pkg"));
	}
};

export const repoRoot = resolveRepositoryRoot();
export const nextRoot = resolveNextRoot();
export const packageWorkspaceRoot = resolvePackageWorkspaceRoot();
export const packageRoot = path.resolve(packageWorkspaceRoot, "npm");
export const phpPackageRoot = path.resolve(packageWorkspaceRoot, "php");
export const laravelComposerLocalPath = path.resolve(
	repoRoot,
	"laravel/composer.local.json",
);
export const laravelComposerLocalExamplePath = path.resolve(
	repoRoot,
	"laravel/composer.local.json.example",
);

type ComposerLocal = {
	repositories?: Array<{ type?: string; url?: string }>;
	require?: Record<string, string>;
};

type PackageJson = {
	name?: string;
	exports?: Record<string, PackageExportTarget>;
	scripts?: Record<string, string>;
};

type PackageExportTarget =
	| string
	| { import?: string; default?: string; types?: string };

export type PackageSource = {
	name: string;
	source: string;
	sha256: string;
};

export type NpmPackageExportSource = PackageSource & {
	exportPath: string;
	importPath: string;
	importTarget: string;
	packageJsonSource: string;
	typesTarget?: string;
};

export type PhpRouteSource = PackageSource & {
	activeRoutes: boolean;
};

const ignoredWalkDirs = new Set([
	".git",
	".next",
	"coverage",
	"dist",
	"node_modules",
	"storybook-static",
	"vendor",
	"workbench",
]);

export const walk = (root: string): string[] => {
	const entries = fs.readdirSync(root, { withFileTypes: true });
	const files: string[] = [];

	for (const entry of entries) {
		const absolute = path.join(root, entry.name);

		if (entry.isDirectory()) {
			if (ignoredWalkDirs.has(entry.name)) {
				continue;
			}

			files.push(...walk(absolute));
			continue;
		}

		files.push(absolute);
	}

	return files;
};

export const sha256File = (file: string) =>
	crypto.createHash("sha256").update(fs.readFileSync(file)).digest("hex");

export const sortPackageSources = <
	T extends { readonly name: string; readonly source: string },
>(
	items: T[],
) =>
	items.sort(
		(left, right) =>
			left.name.localeCompare(right.name) ||
			left.source.localeCompare(right.source),
	);

export const relativeNextFile = (file: string) =>
	path.relative(nextRoot, file).split(path.sep).join("/");

const relativePhpPackageFile = (file: string) =>
	`pkg/php/${path.relative(phpPackageRoot, file).split(path.sep).join("/")}`;

const relativeNpmPackageFile = (file: string) =>
	`pkg/npm/${path.relative(packageRoot, file).split(path.sep).join("/")}`;

export const testFileExists = (testPath: string) => {
	const candidates = [
		path.resolve(nextRoot, testPath),
		path.resolve(repoRoot, testPath),
	];

	return candidates.some((candidate) => fs.existsSync(candidate));
};

export const resolveSourceAbsolutePath = (sourcePath: string) =>
	[
		path.resolve(repoRoot, sourcePath),
		path.resolve(nextRoot, sourcePath),
		path.resolve(repoRoot, "laravel", sourcePath),
		sourcePath.startsWith("pkg/")
			? path.resolve(packageWorkspaceRoot, sourcePath.slice("pkg/".length))
			: "",
	].find((candidate) => candidate !== "" && fs.existsSync(candidate));

export const sourceFileExists = (sourcePath: string) =>
	resolveSourceAbsolutePath(sourcePath) !== undefined;

export const readComposerLocal = () =>
	JSON.parse(
		fs.readFileSync(laravelComposerLocalExamplePath, "utf8"),
	) as ComposerLocal;

export const requiredLaravelPackageNames = () =>
	new Set(Object.keys(readComposerLocal().require ?? {}));

const packageRootForComposerRepository = (url: string) => {
	const varPackagePrefix = "/var/pkg/";

	if (url.startsWith(varPackagePrefix)) {
		return path.resolve(phpPackageRoot, url.slice(varPackagePrefix.length));
	}

	return path.resolve(path.dirname(laravelComposerLocalPath), url);
};

const composerPackageName = (packageDir: string) => {
	const composerJson = path.join(packageDir, "composer.json");

	if (!fs.existsSync(composerJson)) {
		return undefined;
	}

	try {
		return (
			JSON.parse(fs.readFileSync(composerJson, "utf8")) as { name?: string }
		).name;
	} catch {
		return undefined;
	}
};

export const hasActiveLaravelRoute = (file: string) => {
	const source = fs
		.readFileSync(file, "utf8")
		.replace(/\/\/.*$/gm, "")
		.replace(/\/\*[\s\S]*?\*\//g, "");

	return /Route::(?:get|post|put|patch|delete|apiResource|resource)\s*\(/.test(
		source,
	);
};

const packageRouteFiles = (packageDir: string) => {
	const routesDir = path.join(packageDir, "routes");

	if (!fs.existsSync(routesDir)) {
		return [];
	}

	return fs
		.readdirSync(routesDir, { withFileTypes: true })
		.filter((entry) => entry.isFile() && entry.name.endsWith(".php"))
		.map((entry) => path.join(routesDir, entry.name));
};

export const discoverComposerLocalRouteSources = () =>
	sortPackageSources(
		(readComposerLocal().repositories ?? [])
			.filter((repository) => repository.type === "path" && repository.url)
			.map((repository) =>
				packageRootForComposerRepository(repository.url as string),
			)
			.flatMap((packageDir) => {
				const name = composerPackageName(packageDir);

				if (!name) {
					return [];
				}

				return packageRouteFiles(packageDir).map((file) => ({
					name,
					source: relativePhpPackageFile(file),
					sha256: sha256File(file),
					activeRoutes: hasActiveLaravelRoute(file),
				}));
			}),
	);

export const discoverPhpPackageRouteSources = () =>
	sortPackageSources(
		walk(phpPackageRoot)
			.filter((file) => file.endsWith("/composer.json"))
			.flatMap((composerJson) => {
				const packageDir = path.dirname(composerJson);
				const routeFiles = packageRouteFiles(packageDir);

				if (routeFiles.length === 0) {
					return [];
				}

				const name = composerPackageName(packageDir);

				assert.ok(
					name,
					`package route files require a valid composer package name: ${relativePhpPackageFile(composerJson)}`,
				);

				return routeFiles.map((file) => ({
					name,
					source: relativePhpPackageFile(file),
					sha256: sha256File(file),
					activeRoutes: hasActiveLaravelRoute(file),
				}));
			}),
	);

export const discoverInstalledLaravelRouteFiles = () => {
	const requiredPackages = requiredLaravelPackageNames();

	return discoverComposerLocalRouteSources()
		.filter((route) => requiredPackages.has(route.name))
		.filter((route) => route.activeRoutes)
		.map((route) => route.source);
};

export const discoverNpmPackageSources = () =>
	sortPackageSources(
		walk(packageRoot)
			.filter((file) => file.endsWith("package.json"))
			.map((file) => {
				const packageJson = JSON.parse(
					fs.readFileSync(file, "utf8"),
				) as PackageJson;
				const name = packageJson.name;

				assert.ok(name, `Missing package name in ${file}`);

				return {
					name,
					source: relativeNpmPackageFile(file),
					sha256: sha256File(file),
				};
			}),
	);

const packageExportImportTarget = (target: PackageExportTarget) =>
	typeof target === "string" ? target : (target.import ?? target.default);

const packageExportTypesTarget = (target: PackageExportTarget) =>
	typeof target === "string" ? undefined : target.types;

const packageExportImportPath = (packageName: string, exportPath: string) =>
	exportPath === "."
		? packageName
		: `${packageName}/${exportPath.replace(/^\.\//, "")}`;

const sourceEntrypointForExportTarget = (
	packageDir: string,
	target: string,
) => {
	const normalized = target.replace(/^\.\//, "");

	if (!normalized.startsWith("dist/") && !normalized.startsWith("src/")) {
		return undefined;
	}

	const withoutDist = normalized
		.replace(/^dist\//, "src/")
		.replace(/\.(?:mjs|cjs|js|ts|tsx)$/, "");
	const candidates = [
		`${withoutDist}.ts`,
		`${withoutDist}.tsx`,
		path.join(withoutDist, "index.ts"),
		path.join(withoutDist, "index.tsx"),
	].map((candidate) => path.join(packageDir, candidate));

	return candidates.find((candidate) => fs.existsSync(candidate));
};

const tsupBuildEntrypoints = (packageJson: PackageJson) => {
	const buildScript = packageJson.scripts?.build ?? "";
	const match = buildScript.match(/^tsup\s+(.+?)\s+--/);

	if (!match) {
		return [];
	}

	return match[1]
		.split(/\s+/)
		.map((entry) => entry.trim())
		.filter((entry) => entry.startsWith("src/"));
};

export const discoverNpmPackageExportSources = () =>
	sortPackageSources(
		walk(packageRoot)
			.filter((file) => file.endsWith("package.json"))
			.flatMap((file) => {
				const packageDir = path.dirname(file);
				const packageJsonSource = relativeNpmPackageFile(file);
				const packageJson = JSON.parse(
					fs.readFileSync(file, "utf8"),
				) as PackageJson;
				const name = packageJson.name;

				assert.ok(name, `Missing package name in ${file}`);

				const exports = packageJson.exports ?? {};
				const exportedSources = Object.entries(exports).map(
					([exportPath, target]) => {
						const importTarget = packageExportImportTarget(target);

						assert.ok(
							importTarget,
							`${name} export ${exportPath} must declare an import/default target`,
						);

						const sourceFile = sourceEntrypointForExportTarget(
							packageDir,
							importTarget,
						);

						assert.ok(
							sourceFile,
							`${name} export ${exportPath} target ${importTarget} must map to a real src entrypoint`,
						);

						return {
							name,
							exportPath,
							importPath: packageExportImportPath(name, exportPath),
							importTarget,
							packageJsonSource,
							source: relativeNpmPackageFile(sourceFile),
							sha256: sha256File(sourceFile),
							typesTarget: packageExportTypesTarget(target),
						};
					},
				);

				const exportedSourcePaths = new Set(
					exportedSources.map((source) => source.source),
				);
				const unexportedBuildEntrypoints = tsupBuildEntrypoints(packageJson)
					.map((entry) => path.join(packageDir, entry))
					.map(relativeNpmPackageFile)
					.filter((entry) => !exportedSourcePaths.has(entry));

				assert.deepEqual(
					unexportedBuildEntrypoints,
					[],
					`${name} build entrypoints must be exported package contracts`,
				);

				return exportedSources;
			}),
	);
