import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { resolveSourcePath } from "./support/source-paths";

const repoRoot = path.resolve(
  path.dirname(fileURLToPath(import.meta.url)),
  "..",
  "..",
);
const foundationRoot = path.join(
  repoRoot,
  "pkg/npm/photon-foundation/photon/src",
);
const runtimeRoot = path.join(
  repoRoot,
  "nextjs/node_modules/@init/photon/src",
);

const mirroredFiles = [
  "helpers/site-design.ts",
  "modules/system/site/site-design-presets.ts",
  "modules/system/site/site-color-schemes.ts",
  "types.ts",
  "index.ts",
  "modules/system.tsx",
];

for (const relativePath of mirroredFiles) {
  test(`runtime mirror stays byte-identical for ${relativePath}`, () => {
    const foundationSource = fs.readFileSync(
      resolveSourcePath(
        `pkg/npm/photon-foundation/photon/src/${relativePath}`,
      ),
      "utf8",
    );
    const runtimeSource = fs.readFileSync(
      path.join(runtimeRoot, relativePath),
      "utf8",
    );

    assert.equal(runtimeSource, foundationSource);
  });
}
