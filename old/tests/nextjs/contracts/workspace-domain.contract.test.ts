import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";

const repoRoot = path.resolve(
  path.dirname(new URL(import.meta.url).pathname),
  "../..",
);

const nextjsWorkspaceDomainPath = path.resolve(
  repoRoot,
  "nextjs/src/modules/photon/domain/photon-workspace.ts",
);
const packagedWorkspaceServicePath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/api/photon-workspace.service.ts",
);
const packagedWorkspaceTransformerPath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/api/photon-workspace.transformers.ts",
);
const packagedWorkspacePanelPath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/host/workspace-panel-layout.ts",
);

test("workspace domain no longer lives inside the Next.js app layer", () => {
  assert.equal(fs.existsSync(nextjsWorkspaceDomainPath), false);
});

test("workspace contracts moved into the packaged Next.js adapter", () => {
  assert.equal(fs.existsSync(packagedWorkspaceServicePath), true);
  assert.equal(fs.existsSync(packagedWorkspaceTransformerPath), true);
  assert.equal(fs.existsSync(packagedWorkspacePanelPath), true);
});
