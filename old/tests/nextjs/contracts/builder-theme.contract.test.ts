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
  "studio/photon-studio/photon-stage.tsx",
  "studio/editor-dock/editor-dock.tsx",
  "studio/canvas/canvas-top-toolbar.tsx",
  "studio/canvas/canvas-surface-mode-toggle.tsx",
  "studio/photon-studio/builder-sidebars.tsx",
  "studio/page-settings-surface/page-settings-surface.tsx",
  "studio/palette-panel/palette-panel.tsx",
  "studio/palette-panel/palette-card.tsx",
  "studio/inspector-panel/inspector-panel.tsx",
  "studio/inspector-panel/field-editor.tsx",
  "studio/inspector-panel/json-field-editor.tsx",
  "studio/inspector-panel/image-field-editor.tsx",
  "studio/inspector-panel/gallery-field-editor.tsx",
  "studio/shared/constants.ts",
  "studio/shared/status-chip.tsx",
  "studio/shared/toolbar-button.tsx",
  "studio/editor-dock/editor-locale-select.tsx",
  "studio/editor-dock/editor-mode-select.tsx",
  "studio/editor-dock/editor-dock-brand.tsx",
  "studio/editor-dock/editor-page-browser.tsx",
  "studio/editor-dock/get-save-button-meta.ts",
  "studio/editor-dock/editor-save-button.tsx",
  "studio/editor-dock/editor-reset-dialog.tsx",
  "studio/photon-studio/builder-sidebar-edge-toggle.tsx",
  "components/ui/dialog/dialog-content.tsx",
  "components/ui/dialog/dialog-title.tsx",
  "components/ui/dialog/dialog-description.tsx",
];

test("builder theme sources stay mirrored between canonical and runtime packages", () => {
  for (const relativePath of mirroredFiles) {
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

    assert.equal(runtimeSource, foundationSource, relativePath);
  }
});

test("builder chrome derives centralized theme vars from resolved site design settings", () => {
  const stageSource = fs.readFileSync(
    path.join(
      runtimeRoot,
      "studio/photon-studio/photon-stage.tsx",
    ),
    "utf8",
  );

  assert.match(stageSource, /const createBuilderThemeStyle =/);
  assert.match(stageSource, /resolvePhotonSiteDesignSettings/);
  assert.match(stageSource, /"--photon-builder-dock-bg"/);
  assert.match(stageSource, /"--photon-builder-panel"/);
  assert.match(stageSource, /"--photon-builder-text"/);
  assert.match(stageSource, /"--photon-builder-border"/);
  assert.match(stageSource, /data-testid="photon-builder-theme-root"/);
  assert.match(stageSource, /style=\{stageStyle\}/);
  assert.match(stageSource, /(?:browserDocument|document)\.documentElement/);
  assert.match(stageSource, /root\.style\.setProperty/);
});

test("dock, toolbar, sidebars, settings surface, palette, inspector, and builder dialogs consume centralized builder theme vars", () => {
  const sources = [
    "studio/editor-dock/editor-dock.tsx",
    "studio/canvas/canvas-top-toolbar.tsx",
    "studio/canvas/canvas-surface-mode-toggle.tsx",
    "studio/photon-studio/builder-sidebars.tsx",
    "studio/page-settings-surface/page-settings-surface.tsx",
    "studio/palette-panel/palette-panel.tsx",
    "studio/palette-panel/palette-card.tsx",
    "studio/inspector-panel/inspector-panel.tsx",
    "studio/inspector-panel/field-editor.tsx",
    "studio/inspector-panel/json-field-editor.tsx",
    "studio/inspector-panel/image-field-editor.tsx",
    "studio/inspector-panel/gallery-field-editor.tsx",
    "studio/shared/constants.ts",
    "studio/shared/status-chip.tsx",
    "studio/editor-dock/editor-page-browser.tsx",
    "components/ui/dialog/dialog-content.tsx",
    "components/ui/dialog/dialog-title.tsx",
    "components/ui/dialog/dialog-description.tsx",
  ].map((relativePath) => ({
    relativePath,
    source: fs.readFileSync(path.join(runtimeRoot, relativePath), "utf8"),
  }));

  for (const { source } of sources) {
    assert.match(
      source,
      /var\(--photon-builder-(?:border|panel|field|text|accent)/,
    );
  }

  for (const { relativePath, source } of sources.filter(
    ({ relativePath }) =>
      relativePath.includes("image-field-editor") ||
      relativePath.includes("gallery-field-editor"),
  )) {
    assert.doesNotMatch(
      source,
      /border-white\/|text-white\/|bg-\[linear-gradient\(180deg,rgba\(9,17,31,0.88\)/,
      relativePath,
    );
  }
});
