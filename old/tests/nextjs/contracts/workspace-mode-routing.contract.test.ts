import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";

const repoRoot = path.resolve(
	path.dirname(new URL(import.meta.url).pathname),
	"../..",
);

const hostPagePath = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-nextjs/src/host/page.tsx",
);

test("workspace mode routing does not remove mode unless migrating legacy contentLocale", () => {
	const source = fs.readFileSync(hostPagePath, "utf8");

	assert.match(source, /if \(!legacyContentLocale\) \{\s*return;\s*\}/);
	assert.doesNotMatch(
		source,
		/!legacyContentLocale\s*&&\s*\(access\.canManage\s*\|\|\s*!currentMode\)/,
	);
});

test("managed preview mode stays explicit in the URL", () => {
	const source = fs.readFileSync(hostPagePath, "utf8");

	assert.match(
		source,
		/if \(effectiveMode === "preview" && !access\.canManage\) \{\s*params\.delete\("mode"\);\s*\} else \{\s*params\.set\("mode", effectiveMode\);\s*\}/,
	);
});
