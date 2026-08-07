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
const runtimePhotonRoot = path.join(
  repoRoot,
  "nextjs/node_modules/@init/photon/src",
);
const canonicalPhotonRoot = path.join(
  repoRoot,
  "pkg/npm/photon-foundation/photon/src",
);
const profileStarterSourcePath = path.join(
  repoRoot,
  "pkg/npm/photon-foundation/photon-nextjs/src/helpers/default-profile-tree.ts",
);
const runtimePersistenceSourcePath = path.join(
  runtimePhotonRoot,
  "studio/photon-studio/use-studio-persistence.ts",
);
const canonicalPersistenceSourcePath = path.join(
  canonicalPhotonRoot,
  "studio/photon-studio/use-studio-persistence.ts",
);

test("autosave is disabled by default in both canonical and runtime studio persistence", () => {
  const canonicalSource = fs.readFileSync(
    resolveSourcePath(
      "pkg/npm/photon-foundation/photon/src/studio/photon-studio/use-studio-persistence.ts",
    ),
    "utf8",
  );
  const runtimeSource = fs.readFileSync(runtimePersistenceSourcePath, "utf8");
  const helpersSource = fs.readFileSync(
    resolveSourcePath(
      "pkg/npm/photon-foundation/photon/src/studio/photon-studio/persistence-helpers.ts",
    ),
    "utf8",
  );

  assert.match(canonicalSource, /useState\(\s*getDefaultPhotonAutosaveEnabled\b/);
  assert.match(runtimeSource, /useState\(\s*getDefaultPhotonAutosaveEnabled\b/);
  assert.match(
    helpersSource,
    /getDefaultPhotonAutosaveEnabled\s*=\s*\(\s*\)\s*=>\s*false/,
  );
  assert.doesNotMatch(canonicalSource, /useState\(true\)/);
  assert.doesNotMatch(runtimeSource, /useState\(true\)/);
});

test("packaged profile starter keeps header and footer in site regions instead of page blocks", () => {
  // After slice-3 the marketing-demo header/footer assembly moved out of the
  // photon-nextjs adapter and into @init/photon-base-kit, so we now assert
  // the invariant against the kit's source-of-truth instead.
  const baseKitDocumentsSource = fs.readFileSync(
    resolveSourcePath(
      "pkg/npm/photon-foundation/photon-base-kit/src/documents.ts",
    ),
    "utf8",
  );

  assert.match(baseKitDocumentsSource, /withoutSiteShellBlocks/);
  assert.match(baseKitDocumentsSource, /createDefaultSiteRegionEntries/);
  assert.match(baseKitDocumentsSource, /"site-header-shell"/);
  assert.match(baseKitDocumentsSource, /"site-footer-shell"/);
  assert.doesNotMatch(baseKitDocumentsSource, /const withSiteShellBlocks/);

  // The adapter file must stay slim and free of marketing/shell duplication.
  const adapterSource = fs.readFileSync(
    resolveSourcePath(
      "pkg/npm/photon-foundation/photon-nextjs/src/helpers/default-profile-tree.ts",
    ),
    "utf8",
  );
  assert.doesNotMatch(adapterSource, /createDefaultHeaderBlock/);
  assert.doesNotMatch(adapterSource, /createDefaultFooterBlock/);
  assert.doesNotMatch(adapterSource, /site-header-shell/);
  assert.doesNotMatch(adapterSource, /site-footer-shell/);
});
