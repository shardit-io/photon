import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";

const repoRoot = path.resolve(
  path.dirname(new URL(import.meta.url).pathname),
  "../..",
);

const legacyWorkspaceDomainModulePath = path.resolve(
  repoRoot,
  "nextjs/src/modules/photon/domain/photon-workspace.ts",
);
const legacyDemoWorkspaceCommandsPath = path.resolve(
  repoRoot,
  "nextjs/src/modules/photon/state/demo-workspace-commands.ts",
);
const legacyDemoWorkspaceStoragePath = path.resolve(
  repoRoot,
  "nextjs/src/modules/photon/state/demo-workspace-storage.ts",
);
const packagedWorkspaceActionsPath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/components/use-photon-workspace-actions.ts",
);
const packagedProfileStarterPath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/helpers/default-profile-tree.ts",
);

test("legacy demo workspace commands were removed from the Next.js app layer", () => {
  assert.equal(fs.existsSync(legacyWorkspaceDomainModulePath), false);
  assert.equal(fs.existsSync(legacyDemoWorkspaceCommandsPath), false);
  assert.equal(fs.existsSync(legacyDemoWorkspaceStoragePath), false);
});

test("workspace actions and profile starter flows live in the packaged adapter", () => {
  assert.equal(fs.existsSync(packagedWorkspaceActionsPath), true);
  assert.equal(fs.existsSync(packagedProfileStarterPath), true);
});
