import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import { nextRoot, walk } from "./package-source-discovery";

type PackageApiCoverage = {
	assertions: string[];
	behavior: string;
	importPath: string;
	mode:
		| "real-browser-api-db"
		| "real-browser-ssr"
		| "real-browser-ui"
		| "source-contract";
	suite: "fast-contracts" | "fast-state" | "real-stack";
};

export type PackageApiCoverageDeclaration = PackageApiCoverage & {
	testPath: string;
};

const coverageBlockPattern = /\/\*\s*package-api-coverage\s*([\s\S]*?)\s*\*\//g;

const relativeCoveragePath = (file: string) =>
	path.relative(nextRoot, file).split(path.sep).join("/");

const escapeRegExp = (value: string) =>
	value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");

const importsDeclaredPublicPath = (source: string, importPath: string) => {
	const escapedImportPath = escapeRegExp(importPath);
	const staticImportPattern = new RegExp(
		`\\bimport\\s+(?:type\\s+)?(?:[^"'()]+?\\s+from\\s+)?["']${escapedImportPath}["']`,
		"u",
	);
	const dynamicImportPattern = new RegExp(
		`\\bimport\\s*\\(\\s*["']${escapedImportPath}["']\\s*\\)`,
		"u",
	);

	return staticImportPattern.test(source) || dynamicImportPattern.test(source);
};

const coverageRoots = [
	{
		directory: path.resolve(nextRoot, "contracts"),
		suite: "fast-contracts",
	},
	{ directory: path.resolve(nextRoot, "tests-real"), suite: "real-stack" },
	{
		directory: path.resolve(nextRoot, "tests-state"),
		suite: "fast-state",
	},
] as const;

const disallowedCoverageRoots = [path.resolve(nextRoot, "tests")];

const testFilesUnder = (root: string) =>
	walk(root).filter((file) => /\.(?:test|spec)\.tsx?$/.test(file));

const assertNoDisallowedCoverageDeclarations = () => {
	for (const file of disallowedCoverageRoots.flatMap(testFilesUnder)) {
		assert.ok(
			!coverageBlockPattern.test(fs.readFileSync(file, "utf8")),
			`${relativeCoveragePath(file)} is not part of test:fast or run-acceptance.sh and cannot declare package-api-coverage`,
		);
		coverageBlockPattern.lastIndex = 0;
	}
};

export const readPackageApiCoverageDeclarations = () => {
	const coverageDeclarations: PackageApiCoverageDeclaration[] = [];

	assertNoDisallowedCoverageDeclarations();

	for (const { directory, suite } of coverageRoots) {
		for (const file of testFilesUnder(directory)) {
			const source = fs.readFileSync(file, "utf8");
			const sourceWithoutCoverageBlocks = source.replace(
				coverageBlockPattern,
				"",
			);

			for (const match of source.matchAll(coverageBlockPattern)) {
				const declarations = JSON.parse(
					match[1] ?? "[]",
				) as PackageApiCoverage[];

				assert.ok(
					Array.isArray(declarations),
					`${relativeCoveragePath(file)} package-api-coverage block must be a JSON array`,
				);

				for (const declaration of declarations) {
					assert.ok(
						declaration.importPath,
						`${relativeCoveragePath(file)} coverage declaration requires importPath`,
					);
					assert.ok(
						declaration.behavior,
						`${relativeCoveragePath(file)} coverage declaration requires behavior`,
					);
					assert.ok(
						declaration.mode,
						`${relativeCoveragePath(file)} coverage declaration requires mode`,
					);
					assert.equal(
						declaration.suite,
						suite,
						`${relativeCoveragePath(file)} package-api-coverage suite must match its enforced test suite`,
					);
					if (declaration.mode.startsWith("real-browser")) {
						assert.equal(
							declaration.suite,
							"real-stack",
							`${relativeCoveragePath(file)} real-browser package-api-coverage must live in the acceptance real-stack suite`,
						);
					}
					if (declaration.suite !== "real-stack") {
						assert.ok(
							importsDeclaredPublicPath(
								sourceWithoutCoverageBlocks,
								declaration.importPath,
							),
							`${relativeCoveragePath(file)} coverage for ${declaration.importPath} must import that public package path outside package-api-coverage metadata`,
						);
					}
					assert.ok(
						Array.isArray(declaration.assertions) &&
							declaration.assertions.length > 0,
						`${relativeCoveragePath(file)} coverage declaration requires assertion snippets`,
					);

					for (const snippet of declaration.assertions) {
						assert.ok(
							sourceWithoutCoverageBlocks.includes(snippet),
							`${relativeCoveragePath(file)} coverage for ${declaration.importPath} declares missing assertion snippet: ${snippet}`,
						);
					}

					coverageDeclarations.push({
						...declaration,
						testPath: relativeCoveragePath(file),
					});
				}
			}
		}
	}

	return coverageDeclarations;
};
