import assert from "node:assert/strict";
import path from "node:path";
import test from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";
const currentDir = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(currentDir, "../..");
const modulePath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/host/workspace-panel-layout.ts",
);

type WorkspacePanelLayoutModule =
  typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/host/workspace-panel-layout.ts");

const loadModule = async () =>
  import(pathToFileURL(modulePath).href) as Promise<WorkspacePanelLayoutModule>;

test("default workspace panel fits inside the viewport with a visible top offset", async () => {
  const { createDefaultWorkspacePanelRect } = await loadModule();
  const rect = createDefaultWorkspacePanelRect({ width: 1440, height: 900 });

  assert.equal(rect.width, 420);
  assert.equal(rect.x, 996);
  assert.equal(rect.y, 112);
  assert.equal(rect.height, 680);
});

test("default workspace panel leaves drag slack on a 1280x720 viewport", async () => {
  const { createDefaultWorkspacePanelRect } = await loadModule();
  const rect = createDefaultWorkspacePanelRect({ width: 1280, height: 720 });
  const remainingBottomSpace = 720 - rect.height - 16 - rect.y;

  assert.ok(remainingBottomSpace >= 32);
});

test("default workspace panel fits inside narrow mobile viewports", async () => {
  const { createDefaultWorkspacePanelRect } = await loadModule();
  const rect = createDefaultWorkspacePanelRect({ width: 390, height: 844 });

  assert.equal(rect.x, 16);
  assert.equal(rect.width, 358);
  assert.equal(rect.height, 668);
});

test("clamping keeps the workspace panel within the viewport and minimum bounds", async () => {
  const { clampWorkspacePanelRect } = await loadModule();
  const rect = clampWorkspacePanelRect(
    {
      x: -200,
      y: -80,
      width: 120,
      height: 140,
    },
    { width: 960, height: 720 },
  );

  assert.deepEqual(rect, {
    x: 16,
    y: 16,
    width: 320,
    height: 360,
  });
});

test("west-side resize preserves the right edge while respecting minimum width", async () => {
  const { resizeWorkspacePanelRect } = await loadModule();
  const rect = resizeWorkspacePanelRect(
    {
      x: 700,
      y: 120,
      width: 420,
      height: 600,
    },
    { width: 1280, height: 900 },
    "w",
    220,
    0,
  );

  assert.equal(rect.x + rect.width, 1120);
  assert.equal(rect.width, 320);
  assert.equal(rect.x, 800);
});
