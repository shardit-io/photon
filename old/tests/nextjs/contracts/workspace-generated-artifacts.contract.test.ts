import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { readSource } from "./support/source-paths";

const repoRoot = path.resolve(
	path.dirname(fileURLToPath(import.meta.url)),
	"..",
	"..",
	"..",
);

test("nextjs stays thin and does not keep legacy workspace mirror generators", () => {
	assert.equal(
		fs.existsSync(
			path.resolve(
				repoRoot,
				"nextjs/scripts/sync-workspace-domain-mirrors.mjs",
			),
		),
		false,
	);
	assert.equal(
		fs.existsSync(
			path.resolve(
				repoRoot,
				"nextjs/src/modules/photon/domain/photon-workspace.ts",
			),
		),
		false,
	);
	assert.equal(
		fs.existsSync(
			path.resolve(
				repoRoot,
				"nextjs/src/modules/photon/components/workspace-shortcuts.ts",
			),
		),
		false,
	);
});

test("contract import sandboxes are created outside the repository tree", () => {
	const presetContract = readSource(
		"nextjs/contracts/preset-contracts.test.ts",
	);
	const baseKitContract = readSource(
		"nextjs/contracts/demo-kit-preset-documents.test.ts",
	);
	const combined = `${presetContract}\n${baseKitContract}`;

	assert.match(combined, /from "node:os"/);
	assert.match(combined, /os\.tmpdir\(\)/);
	assert.doesNotMatch(combined, /nextjs\/\.tmp-contract-/);
});
