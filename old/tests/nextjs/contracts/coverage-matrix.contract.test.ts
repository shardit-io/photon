import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";
import {
	laravelCoverageRows,
	laravelRouteExclusions,
} from "./coverage-manifests/laravel";
import {
	nextPageCoverageTargets,
	nextRouteCoverageTargets,
} from "./coverage-manifests/nextjs";
import {
	npmPackageSourceSnapshot,
	phpPackageRouteSourceSnapshot,
} from "./coverage-manifests/package-source-snapshot";
import { packageCoverageTargets } from "./coverage-manifests/packages";
import type { CoverageRow } from "./coverage-manifests/types";
import {
	discoverInstalledLaravelRouteFiles,
	discoverNpmPackageExportSources,
	discoverNpmPackageSources,
	discoverPhpPackageRouteSources,
	hasActiveLaravelRoute,
	laravelComposerLocalExamplePath,
	laravelComposerLocalPath,
	nextRoot,
	relativeNextFile,
	repoRoot,
	resolveSourceAbsolutePath,
	requiredLaravelPackageNames,
	sourceFileExists,
	testFileExists,
	walk,
} from "./support/package-source-discovery";

test("coverage registrations stay in bounded feature manifests", () => {
	const source = fs.readFileSync(
		path.resolve(nextRoot, "contracts/coverage-matrix.contract.test.ts"),
		"utf8",
	);
	const manifestDir = path.resolve(nextRoot, "contracts/coverage-manifests");

	for (const manifest of [
		"packages.ts",
		"nextjs.ts",
		"laravel.ts",
		"package-source-snapshot.ts",
	]) {
		assert.ok(
			fs.existsSync(path.join(manifestDir, manifest)),
			`missing coverage manifest ${manifest}`,
		);
	}

	assert.match(source, /coverage-manifests\/packages/);
	assert.match(source, /coverage-manifests\/nextjs/);
	assert.match(source, /coverage-manifests\/laravel/);
	assert.match(source, /coverage-manifests\/package-source-snapshot/);
	assert.doesNotMatch(source, /"@init\/auth":/);
	assert.doesNotMatch(source, /"app\/api\/backend\/\[\.\.\.path\]\/route.ts"/);
	assert.equal(
		source.includes(`"${["laravel:api", "auth"].join(":")}"`),
		false,
	);
});

test("Laravel API route coverage is source-driven from installed package routes", () => {
	const coveredSources = new Set(laravelCoverageRows.map((row) => row.source));
	const discoveredSources = discoverInstalledLaravelRouteFiles();
	const missingSources = discoveredSources.filter(
		(source) => !coveredSources.has(source),
	);
	const staleSources = laravelCoverageRows
		.filter((row) => row.source.startsWith("pkg/php/"))
		.map((row) => row.source)
		.filter((source) => {
			const absoluteSource = path.resolve(repoRoot, source);

			return (
				!fs.existsSync(absoluteSource) || !hasActiveLaravelRoute(absoluteSource)
			);
		});

	assert.deepEqual(
		missingSources,
		[],
		"Every active installed package route file must have an explicit real-flow coverage row.",
	);
	assert.deepEqual(
		staleSources,
		[],
		"Laravel package coverage rows must point at active route files.",
	);
});

test("package source surfaces match the committed audit snapshot", () => {
	assert.deepEqual(
		discoverNpmPackageSources(),
		npmPackageSourceSnapshot,
		"Update coverage-manifests/package-source-snapshot.ts when the npm package source surface intentionally changes.",
	);
	assert.deepEqual(
		discoverPhpPackageRouteSources(),
		phpPackageRouteSourceSnapshot,
		"Update coverage-manifests/package-source-snapshot.ts when first-party PHP package route files intentionally change.",
	);
});

test("Laravel composer local manifest is generated from the committed fixture", () => {
	const gitignore = fs.readFileSync(
		path.resolve(repoRoot, "laravel/.gitignore"),
		"utf8",
	);
	const syncScript = fs.readFileSync(
		path.resolve(nextRoot, "scripts/sync-laravel-composer-local.sh"),
		"utf8",
	);
	const example = fs.readFileSync(laravelComposerLocalExamplePath, "utf8");

	assert.match(gitignore, /\/composer\.local\.\*/);
	assert.match(gitignore, /!\/composer\.local\.json\.example/);
	assert.match(syncScript, /composer\.local\.json\.example/);
	assert.match(syncScript, /cp "\$example" "\$target"/);

	if (fs.existsSync(laravelComposerLocalPath)) {
		assert.equal(
			fs.readFileSync(laravelComposerLocalPath, "utf8"),
			example,
			"ignored composer.local.json must match the committed example; run scripts/sync-laravel-composer-local.sh",
		);
	}
});

test("Laravel API route exclusions are explicit and not part of the installed test app", () => {
	const requiredPackages = requiredLaravelPackageNames();
	const coveredSources = new Set(laravelCoverageRows.map((row) => row.source));
	const exclusionSources = new Set<string>();

	for (const exclusion of laravelRouteExclusions) {
		const absoluteSource = resolveSourceAbsolutePath(exclusion.source);

		assert.ok(
			exclusion.reason.length > 80,
			`${exclusion.source} needs a useful exclusion reason`,
		);
		assert.ok(
			absoluteSource,
			`${exclusion.source} exclusion source is missing`,
		);
		assert.ok(
			hasActiveLaravelRoute(absoluteSource),
			`${exclusion.source} does not declare active routes`,
		);
		assert.equal(
			requiredPackages.has(exclusion.packageName),
			false,
			`${exclusion.packageName} is required by composer.local.json and must be covered instead of excluded`,
		);
		assert.equal(
			coveredSources.has(exclusion.source),
			false,
			`${exclusion.source} cannot be both covered and excluded`,
		);
		exclusionSources.add(exclusion.source);
	}

	const uncoveredActiveSources = discoverPhpPackageRouteSources()
		.filter((route) => route.activeRoutes)
		.map((route) => route.source)
		.filter((source) => !coveredSources.has(source))
		.filter((source) => !exclusionSources.has(source));

	assert.deepEqual(
		uncoveredActiveSources,
		[],
		"Every active first-party package route file must be covered or explicitly excluded.",
	);
});

const discoverPackageRows = (): CoverageRow[] => {
	const exportSources = discoverNpmPackageExportSources();

	return discoverNpmPackageSources().flatMap((source) => {
		const name = source.name;
		assert.ok(
			packageCoverageTargets[name],
			`Coverage matrix has no test mapping for package ${name}`,
		);

		const packageTarget = packageCoverageTargets[name];
		const packageRow = {
			id: `package:${name}`,
			kind: "package" as const,
			source: source.source,
			test: packageTarget.test,
			mode: packageTarget.mode,
		};

		const exportRows = exportSources
			.filter((exportSource) => exportSource.name === name)
			.map((exportSource) => ({
				id: `package-export:${name}:${exportSource.exportPath}`,
				kind: "package" as const,
				source: exportSource.source,
				test: packageTarget.test,
				mode: packageTarget.mode,
			}));

		return [packageRow, ...exportRows];
	});
};

const discoverNextRows = (): CoverageRow[] =>
	walk(path.resolve(nextRoot, "app"))
		.filter((file) => file.endsWith("/route.ts") || file.endsWith("/page.tsx"))
		.map((file) => {
			const source = relativeNextFile(file);
			const coverage = source.endsWith("/route.ts")
				? nextRouteCoverageTargets[source]
				: nextPageCoverageTargets[source];

			assert.ok(coverage, `Coverage matrix has no test mapping for ${source}`);

			return {
				id: `nextjs:${source}`,
				kind: "nextjs",
				source,
				test: coverage.test,
				mode: coverage.mode,
			};
		});

test("coverage matrix enumerates Next routes, Laravel APIs, and npm package surfaces", () => {
	const rows = [
		...discoverNextRows(),
		...discoverPackageRows(),
		...laravelCoverageRows,
	].sort((left, right) => left.id.localeCompare(right.id));

	assert.ok(
		rows.length >= 35,
		"coverage matrix should enumerate every surface",
	);

	for (const row of rows) {
		assert.ok(row.id, "coverage row requires id");
		assert.ok(row.source, `${row.id} requires source`);
		assert.ok(
			sourceFileExists(row.source),
			`${row.id} source does not exist: ${row.source}`,
		);
		assert.ok(row.test, `${row.id} requires test`);
		assert.ok(
			testFileExists(row.test),
			`${row.id} test does not exist: ${row.test}`,
		);
	}

	const missingPackageMappings = Object.keys(packageCoverageTargets).filter(
		(packageName) => !rows.some((row) => row.id === `package:${packageName}`),
	);
	assert.deepEqual(missingPackageMappings, []);

	const packageJson = JSON.parse(
		fs.readFileSync(path.resolve(nextRoot, "package.json"), "utf8"),
	) as { scripts: Record<string, string> };
	const acceptanceScript = fs.readFileSync(
		path.resolve(nextRoot, "scripts/run-acceptance.sh"),
		"utf8",
	);
	assert.match(packageJson.scripts["laravel:test"], /php artisan test/);
	assert.match(acceptanceScript, /pnpm laravel:test/);
});

test("npm package exports are source-backed and included in the coverage matrix", () => {
	const exportSources = discoverNpmPackageExportSources();

	assert.ok(
		exportSources.length >= 25,
		"package export coverage should include public package entrypoints, not only package.json files",
	);

	for (const source of exportSources) {
		assert.ok(
			packageCoverageTargets[source.name],
			`Coverage matrix has no test mapping for package export ${source.name} ${source.exportPath}`,
		);
		assert.match(
			source.source,
			/^pkg\/npm\/.+\/src\/.+\.(?:ts|tsx)$/,
			`${source.name} ${source.exportPath} must resolve to source, not generated dist`,
		);
	}

	assert.ok(
		exportSources.some(
			(source) =>
				source.name === "@init/photon-nextjs" &&
				source.exportPath === "./server" &&
				source.source.endsWith("/src/server.ts"),
		),
		"server adapter exports must stay part of the source coverage audit",
	);
});
