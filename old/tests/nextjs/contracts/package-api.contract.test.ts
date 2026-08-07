import assert from "node:assert/strict";
import fs from "node:fs";
import test from "node:test";
import { highRiskPackageExportCoverage } from "./coverage-manifests/package-api";
import {
	distSnapshotHasTarget,
	ensureGeneratedDistArtifactsFresh,
	forbiddenPackageGitArtifacts,
	packedSnapshotHasTarget,
	resolvedPackageTargetPath,
	validatePackageExportDeclarations,
	validatePackageRuntimeImports,
} from "./support/package-api-artifacts";
import { readPackageApiCoverageDeclarations } from "./support/package-api-coverage";
import { discoverNpmPackageExportSources } from "./support/package-source-discovery";

test("public package exports resolve to real consumer-facing package targets", () => {
	ensureGeneratedDistArtifactsFresh();

	const exports = discoverNpmPackageExportSources();

	assert.ok(exports.length >= 40, "expected all package public exports");

	for (const exportSource of exports) {
		assert.ok(
			fs.existsSync(
				resolvedPackageTargetPath(
					exportSource.packageJsonSource,
					exportSource.importTarget,
				),
			),
			`${exportSource.importPath} import target must exist`,
		);
	}

	validatePackageRuntimeImports(exports);
});

test("public package exports have matching generated artifacts when they target dist", () => {
	ensureGeneratedDistArtifactsFresh();

	for (const exportSource of discoverNpmPackageExportSources()) {
		if (!exportSource.importTarget.startsWith("./dist/")) {
			const importArtifact = resolvedPackageTargetPath(
				exportSource.packageJsonSource,
				exportSource.importTarget,
			);

			assert.ok(
				fs.existsSync(importArtifact),
				`${exportSource.importPath} import target is missing: ${exportSource.importTarget}`,
			);
			assert.match(
				exportSource.importTarget,
				/^\.\/src\/.+\.(?:ts|tsx)$/,
				`${exportSource.importPath} non-dist exports must point at source files`,
			);
			continue;
		}

		assert.ok(
			exportSource.typesTarget,
			`${exportSource.importPath} dist export must declare a generated types target`,
		);
		assert.ok(
			distSnapshotHasTarget(exportSource, exportSource.importTarget),
			`${exportSource.importPath} import target is missing from the committed dist snapshot: ${exportSource.importTarget}`,
		);
		assert.ok(
			distSnapshotHasTarget(exportSource, exportSource.typesTarget),
			`${exportSource.importPath} types target is missing from the committed dist snapshot: ${exportSource.typesTarget}`,
		);
		assert.ok(
			packedSnapshotHasTarget(exportSource, exportSource.importTarget),
			`${exportSource.importPath} import target is missing from the packed package contents: ${exportSource.importTarget}`,
		);
		assert.ok(
			packedSnapshotHasTarget(exportSource, exportSource.typesTarget),
			`${exportSource.importPath} types target is missing from the packed package contents: ${exportSource.typesTarget}`,
		);
	}
});

test("audited package repositories do not track install output or dependency caches", () => {
	assert.deepEqual(
		forbiddenPackageGitArtifacts(),
		[],
		"package git state must not contain node_modules, .ignored dependency caches, vendor caches, or install output",
	);
});

test("public package declaration files type-check from consumer package imports", () => {
	validatePackageExportDeclarations(discoverNpmPackageExportSources());
});

test("high-risk package exports are mapped to real runtime or source-contract tests", () => {
	const importPaths = new Set(
		discoverNpmPackageExportSources().map(
			(exportSource) => exportSource.importPath,
		),
	);
	const coverageDeclarations = readPackageApiCoverageDeclarations();

	for (const coverage of highRiskPackageExportCoverage) {
		assert.ok(
			importPaths.has(coverage.importPath),
			`${coverage.importPath} must remain in the public export audit`,
		);

		for (const behavior of coverage.behaviors) {
			const evidence = coverageDeclarations.find(
				(declaration) =>
					declaration.importPath === coverage.importPath &&
					declaration.behavior === behavior,
			);

			assert.ok(
				evidence,
				`${coverage.importPath} coverage behavior is missing from colocated package-api-coverage metadata: ${behavior}`,
			);
		}
	}
});
