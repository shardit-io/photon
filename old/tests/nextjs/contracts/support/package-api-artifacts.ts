import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import {
	discoverNpmPackageExportSources,
	nextRoot,
	packageWorkspaceRoot,
	type NpmPackageExportSource,
	repoRoot,
	sha256File,
	walk,
} from "./package-source-discovery";

const npmEntrypoint = process.env.npm_execpath;
let distFreshnessChecked = false;
const distArtifactSnapshots = new Map<string, ReadonlySet<string>>();
const packedArtifactSnapshots = new Map<string, ReadonlySet<string>>();

export const resolvedPackageTargetPath = (
	packageJsonSource: string,
	target: string,
) =>
	path.resolve(
		packageDirForSource(packageJsonSource),
		target.replace(/^\.\//, ""),
	);

const packageDirForSource = (packageJsonSource: string) =>
	sourcePackageDirForSource(packageJsonSource) ??
	path.resolve(repoRoot, path.dirname(packageJsonSource));

const hostPackageRoot = () =>
	[
		process.env.PACKAGE_SOURCE_ROOT?.trim(),
		process.env.HOST_PACKAGE_ROOT?.trim(),
		"/package-source-root",
		path.resolve(repoRoot, "pkg"),
	]
		.filter((candidate): candidate is string => Boolean(candidate))
		.map((candidate) => path.resolve(candidate))
		.find((candidate) => fs.existsSync(candidate));

const linkHermeticConsumerNodeModules = (
	consumerDir: string,
	exportSources: readonly NpmPackageExportSource[],
) => {
	const hostNodeModules = path.resolve(process.cwd(), "node_modules");
	const consumerNodeModules = path.join(consumerDir, "node_modules");

	assert.ok(
		fs.existsSync(hostNodeModules),
		"host node_modules are required for hermetic package API import checks",
	);

	fs.mkdirSync(consumerNodeModules, { recursive: true });

	const linkedNodeModuleRoots = new Set<string>();
	const linkNodeModuleEntries = (sourceNodeModules: string, depth = 0) => {
		if (!fs.existsSync(sourceNodeModules)) {
			return;
		}

		const realSourceNodeModules = fs.realpathSync(sourceNodeModules);

		if (linkedNodeModuleRoots.has(realSourceNodeModules) || depth > 4) {
			return;
		}

		linkedNodeModuleRoots.add(realSourceNodeModules);

		for (const entry of fs.readdirSync(sourceNodeModules)) {
			if (entry === "@init") {
				continue;
			}

			const source = path.join(sourceNodeModules, entry);

			if (entry.startsWith("@")) {
				const targetScope = path.join(consumerNodeModules, entry);

				fs.mkdirSync(targetScope, { recursive: true });

				for (const scopedEntry of fs.readdirSync(source)) {
					const scopedSource = path.join(source, scopedEntry);
					const scopedTarget = path.join(targetScope, scopedEntry);

					if (!fs.existsSync(scopedTarget)) {
						fs.symlinkSync(scopedSource, scopedTarget, "dir");
					}

					linkNodeModuleEntries(
						path.join(fs.realpathSync(scopedSource), "node_modules"),
						depth + 1,
					);
				}

				continue;
			}

			const target = path.join(consumerNodeModules, entry);

			if (!fs.existsSync(target)) {
				fs.symlinkSync(
					source,
					target,
					fs.statSync(source).isDirectory() ? "dir" : "file",
				);
			}

			if (fs.statSync(source).isDirectory()) {
				linkNodeModuleEntries(
					path.join(fs.realpathSync(source), "node_modules"),
					depth + 1,
				);
			}
		}
	};

	linkNodeModuleEntries(hostNodeModules);

	const initScopeDir = path.join(consumerNodeModules, "@init");
	fs.mkdirSync(initScopeDir, { recursive: true });

	for (const exportSource of exportSources) {
		if (!exportSource.name.startsWith("@init/")) {
			continue;
		}

		const packageName = exportSource.name.replace(/^@init\//, "");
		const target = path.join(initScopeDir, packageName);

		if (fs.existsSync(target)) {
			continue;
		}

		const sourcePackageDir = packageDirForSource(exportSource.packageJsonSource);

		linkNodeModuleEntries(path.join(sourcePackageDir, "node_modules"));

		fs.mkdirSync(target, { recursive: true });
		fs.copyFileSync(
			path.join(sourcePackageDir, "package.json"),
			path.join(target, "package.json"),
		);

		for (const entry of ["dist", "src"]) {
			const sourceEntry = path.join(sourcePackageDir, entry);

			if (!fs.existsSync(sourceEntry)) {
				continue;
			}

			fs.symlinkSync(sourceEntry, path.join(target, entry), "dir");
		}
	}
};

const sourcePackageDirForSource = (packageJsonSource: string) => {
	const root = hostPackageRoot();

	if (!root) {
		return undefined;
	}

	return path.join(root, path.dirname(packageJsonSource).replace(/^pkg\//, ""));
};

const runNpm = (
	args: string[],
	options: Parameters<typeof execFileSync>[2] = {},
) =>
	npmEntrypoint
		? execFileSync(process.execPath, [npmEntrypoint, ...args], options)
		: execFileSync("npm", args, options);

const runTypeScriptCompiler = (
	args: string[],
	options: Parameters<typeof execFileSync>[2] = {},
) => {
	const compiler = [
		process.env.TSC_BINARY?.trim(),
		path.resolve(nextRoot, "node_modules/.bin/tsc"),
		path.resolve(process.cwd(), "node_modules/.bin/tsc"),
		path.resolve(
			packageWorkspaceRoot,
			"npm/photon-foundation/photon/node_modules/.bin/tsc",
		),
	]
		.filter((candidate): candidate is string => Boolean(candidate))
		.find((candidate) => fs.existsSync(candidate));

	assert.ok(compiler, "TypeScript compiler binary is required for package API audit");

	try {
		return execFileSync(compiler, args, {
			...options,
			env: {
				...process.env,
				...(options.env ?? {}),
			},
		});
	} catch (error) {
		const output = error as {
			message?: string;
			stderr?: Buffer | string;
			stdout?: Buffer | string;
		};
		const stdout = output.stdout?.toString() ?? "";
		const stderr = output.stderr?.toString() ?? "";

		assert.fail(
			[
				`TypeScript package API declaration check failed: ${output.message ?? ""}`,
				stdout,
				stderr,
			]
				.filter(Boolean)
				.join("\n"),
		);
	}
};

const hashFilesUnder = (root: string) =>
	Object.fromEntries(
		(fs.existsSync(root) ? walk(root) : [])
			.filter((file) => fs.statSync(file).isFile())
			.map((file) => [
				path.relative(root, file).split(path.sep).join("/"),
				sha256File(file),
			])
			.sort(([left], [right]) => left.localeCompare(right)),
	);

const generatedExecutableNamePattern =
	/^(chunk|editable-gallery|editable-image|editable-rich-text|editable-text|editable-textarea)-[A-Z0-9_-]+\.js$/;

const stableExecutableArtifactsUnder = (root: string) => {
	const entries: string[] = [];
	const generated: Record<string, number> = {};

	for (const file of fs.existsSync(root) ? walk(root) : []) {
		if (!fs.statSync(file).isFile() || !file.endsWith(".js")) {
			continue;
		}

		const relative = path.relative(root, file).split(path.sep).join("/");
		const generatedMatch = path
			.basename(relative)
			.match(generatedExecutableNamePattern);

		if (generatedMatch) {
			generated[generatedMatch[1]] = (generated[generatedMatch[1]] ?? 0) + 1;
		} else {
			entries.push(relative);
		}
	}

	return {
		entries: entries.sort(),
		generated,
	};
};

const distRelativeTarget = (target: string) =>
	target.replace(/^\.\//, "").replace(/^dist\//, "");

const packageRelativeTarget = (target: string) => target.replace(/^\.\//, "");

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

const copyPackageForBuild = (packageJsonSource: string) => {
	const stagedRepoRoot = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-package-api-build-"),
	);
	const stagedPackageRoot = path.join(stagedRepoRoot, "pkg/npm");

	fs.mkdirSync(path.dirname(stagedPackageRoot), { recursive: true });
	fs.cpSync(path.resolve(packageWorkspaceRoot, "npm"), stagedPackageRoot, {
		filter: (source) =>
			path.basename(source) !== "node_modules" &&
			!source.includes(`${path.sep}node_modules${path.sep}`),
		recursive: true,
	});

	const stagedPackageDir = path.join(
		stagedRepoRoot,
		path.dirname(packageJsonSource),
	);

	installPackageDependencies(stagedPackageDir);

	return { stagedPackageDir, stagedRepoRoot };
};

const packedFilesForPackage = (packageDir: string) => {
	const packDir = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-package-api-pack-"),
	);

	try {
		// Always use `npm pack` here. `pnpm pack` doesn't support
		// `--ignore-scripts`, and we only need a tarball for inspection — no
		// dependency of npm/pnpm parity is required.
		execFileSync(
			"npm",
			["pack", "--ignore-scripts", "--pack-destination", packDir],
			{
				cwd: packageDir,
				encoding: "utf8",
				stdio: "pipe",
			},
		);

		const tarball = fs
			.readdirSync(packDir)
			.find((entry) => entry.endsWith(".tgz"));

		assert.ok(tarball, `npm pack did not produce a tarball for ${packageDir}`);

		return new Set(
			execFileSync("tar", ["-tf", path.join(packDir, tarball)], {
				encoding: "utf8",
			})
				.split("\n")
				.map((entry) => entry.trim())
				.filter(Boolean)
				.map((entry) => entry.replace(/^package\//, "")),
		);
	} finally {
		fs.rmSync(packDir, { force: true, recursive: true });
	}
};

export const ensureGeneratedDistArtifactsFresh = () => {
	if (distFreshnessChecked) {
		return;
	}

	const distPackages = new Map<
		string,
		{ name: string; packageJsonSource: string }
	>();

	for (const exportSource of discoverNpmPackageExportSources()) {
		if (exportSource.importTarget.startsWith("./dist/")) {
			distPackages.set(exportSource.packageJsonSource, {
				name: exportSource.name,
				packageJsonSource: exportSource.packageJsonSource,
			});
		}
	}

	for (const packageSource of distPackages.values()) {
		const packageDir = packageDirForSource(packageSource.packageJsonSource);
		const distDir = path.join(packageDir, "dist");
		const beforeBuild = hashFilesUnder(distDir);
		const stableBeforeBuild = stableExecutableArtifactsUnder(distDir);
		distArtifactSnapshots.set(
			packageSource.packageJsonSource,
			new Set(Object.keys(beforeBuild)),
		);

		if (process.env.PACKAGE_API_REBUILD_DIST !== "1") {
			packedArtifactSnapshots.set(
				packageSource.packageJsonSource,
				packedFilesForPackage(packageDir),
			);
			continue;
		}

		const { stagedPackageDir, stagedRepoRoot } = copyPackageForBuild(
			packageSource.packageJsonSource,
		);

		try {
			runNpm(["run", "build"], {
				cwd: stagedPackageDir,
				env: {
					...process.env,
					PATH: [
						path.join(stagedPackageDir, "node_modules/.bin"),
						path.resolve(process.cwd(), "node_modules/.bin"),
						process.env.PATH ?? "",
					].join(path.delimiter),
				},
				encoding: "utf8",
				stdio: "pipe",
			});

			assert.deepEqual(
				stableExecutableArtifactsUnder(path.join(stagedPackageDir, "dist")),
				stableBeforeBuild,
				`${packageSource.name} generated executable dist artifacts are stale; run the package build and commit the regenerated dist output`,
			);
			packedArtifactSnapshots.set(
				packageSource.packageJsonSource,
				packedFilesForPackage(stagedPackageDir),
			);
		} finally {
			fs.rmSync(stagedRepoRoot, { force: true, recursive: true });
		}
	}

	distFreshnessChecked = true;
};

export const distSnapshotHasTarget = (
	exportSource: NpmPackageExportSource,
	target: string,
) =>
	distArtifactSnapshots
		.get(exportSource.packageJsonSource)
		?.has(distRelativeTarget(target));

export const packedSnapshotHasTarget = (
	exportSource: NpmPackageExportSource,
	target: string,
) =>
	packedArtifactSnapshots
		.get(exportSource.packageJsonSource)
		?.has(packageRelativeTarget(target));

export const exportedDistTargetIsTracked = (
	exportSource: NpmPackageExportSource,
	target: string,
) => {
	const sourcePackageDir = sourcePackageDirForSource(
		exportSource.packageJsonSource,
	);

	assert.ok(
		sourcePackageDir,
		"PACKAGE_SOURCE_ROOT must point at the host package root so dist export tracking can be audited",
	);

	assert.ok(
		fs.existsSync(sourcePackageDir),
		`package source root is missing for ${exportSource.name}: ${sourcePackageDir}`,
	);

	try {
		execFileSync(
			"git",
			[
				"-c",
				"safe.directory=*",
				"-C",
				sourcePackageDir,
				"ls-files",
				"--error-unmatch",
				packageRelativeTarget(target),
			],
			{
				env: {
					...process.env,
					GIT_DISCOVERY_ACROSS_FILESYSTEM: "1",
				},
				stdio: "pipe",
			},
		);
		return true;
	} catch {
		return false;
	}
};

const forbiddenInstallArtifactPattern =
	/(^|\/)(?:node_modules|vendor|\.pnpm-store|\.yarn|\.turbo|\.next|storybook-static)(?:\/|$)|(^|\/)\.ignored(?:\/|$)/;

export const forbiddenPackageGitArtifacts = () => {
	const sourcePackageRoot = hostPackageRoot();

	assert.ok(
		sourcePackageRoot,
		"PACKAGE_SOURCE_ROOT must point at the host package root so package git artifact hygiene can be audited",
	);

	const output = execFileSync(
		"git",
		[
			"-c",
			"safe.directory=*",
			"-C",
			sourcePackageRoot,
			"ls-files",
			"--cached",
			"--others",
			"--exclude-standard",
			"--",
			":(glob)**/node_modules/**",
			":(glob)**/.ignored/**",
			":(glob)**/vendor/**",
			":(glob)**/.pnpm-store/**",
			":(glob)**/.yarn/**",
			":(glob)**/.turbo/**",
			":(glob)**/.next/**",
			":(glob)**/storybook-static/**",
		],
		{
			encoding: "utf8",
			env: {
				...process.env,
				GIT_DISCOVERY_ACROSS_FILESYSTEM: "1",
			},
		},
	);

	return output
		.split("\n")
		.map((entry) => entry.trim())
		.filter(Boolean)
		.filter((entry) => forbiddenInstallArtifactPattern.test(entry));
};

export const validatePackageExportDeclarations = (
	exportSources: readonly NpmPackageExportSource[],
) => {
	const generatedExportSources = exportSources.filter(
		(exportSource) =>
			exportSource.importTarget.startsWith("./dist/") &&
			exportSource.typesTarget,
	);
	const consumerDir = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-package-api-types-"),
	);

	try {
		fs.symlinkSync(
			path.resolve(process.cwd(), "node_modules"),
			path.join(consumerDir, "node_modules"),
			"dir",
		);
		const consumerFile = path.join(consumerDir, "package-api-consumer.ts");
		const tsconfigFile = path.join(consumerDir, "tsconfig.json");
		const packageApiPaths = Object.fromEntries(
			generatedExportSources.map((exportSource) => [
				exportSource.importPath,
				[
					path.relative(
						consumerDir,
						resolvedPackageTargetPath(
							exportSource.packageJsonSource,
							exportSource.typesTarget as string,
						),
					),
				],
			]),
		);
		const source = generatedExportSources
			.map(
				(exportSource, index) =>
					`import * as export${index} from ${JSON.stringify(exportSource.importPath)};\nvoid export${index};`,
			)
			.join("\n");

		fs.writeFileSync(consumerFile, source, "utf8");
		fs.writeFileSync(
			tsconfigFile,
			JSON.stringify(
				{
					compilerOptions: {
						allowSyntheticDefaultImports: true,
						baseUrl: ".",
						esModuleInterop: true,
						exactOptionalPropertyTypes: false,
						jsx: "react-jsx",
						module: "ESNext",
						moduleResolution: "Bundler",
						noEmit: true,
						skipLibCheck: true,
						strict: true,
						target: "ES2022",
						lib: ["DOM", "ES2024"],
						paths: packageApiPaths,
					},
					files: [consumerFile],
				},
				null,
				2,
			),
			"utf8",
		);

		runTypeScriptCompiler(["-p", tsconfigFile], {
			cwd: consumerDir,
			encoding: "utf8",
			stdio: "pipe",
		});
	} finally {
		fs.rmSync(consumerDir, { force: true, recursive: true });
	}
};

export const validatePackageRuntimeImports = (
	exportSources: readonly NpmPackageExportSource[],
) => {
	const generatedExportSources = exportSources.filter((exportSource) =>
		exportSource.importTarget.startsWith("./dist/"),
	);
	const consumerDir = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-package-api-runtime-"),
	);

	try {
		linkHermeticConsumerNodeModules(consumerDir, exportSources);

		const consumerFile = path.join(consumerDir, "package-api-consumer.mjs");
		const source = generatedExportSources
			.map(
				(exportSource, index) =>
					`import * as export${index} from ${JSON.stringify(exportSource.importPath)};\nvoid export${index};`,
			)
			.join("\n");

		fs.writeFileSync(
			path.join(consumerDir, "package.json"),
			JSON.stringify({ type: "module" }, null, 2),
			"utf8",
		);
		fs.writeFileSync(consumerFile, source, "utf8");

		const tsxBinary = path.resolve(nextRoot, "node_modules/.bin/tsx");
		const runtimeCommand = fs.existsSync(tsxBinary)
			? {
					file: tsxBinary,
					args: [consumerFile],
					env: {
						...process.env,
						TSX_TSCONFIG_PATH: path.resolve(nextRoot, "tsconfig.json"),
						NODE_OPTIONS: [
							process.env.NODE_OPTIONS,
							"--preserve-symlinks",
						]
							.filter(Boolean)
							.join(" "),
					},
				}
			: {
					file: process.execPath,
					args: ["--preserve-symlinks", consumerFile],
					env: process.env,
				};

		try {
			execFileSync(runtimeCommand.file, runtimeCommand.args, {
				cwd: consumerDir,
				encoding: "utf8",
				env: runtimeCommand.env,
				stdio: "pipe",
			});
		} catch (error) {
			const output = error as {
				message?: string;
				stderr?: Buffer | string;
				stdout?: Buffer | string;
			};
			const stdout = output.stdout?.toString() ?? "";
			const stderr = output.stderr?.toString() ?? "";

			assert.fail(
				[
					`Package API runtime import check failed: ${output.message ?? ""}`,
					stdout,
					stderr,
				]
					.filter(Boolean)
					.join("\n"),
			);
		}
	} finally {
		fs.rmSync(consumerDir, { force: true, recursive: true });
	}
};
