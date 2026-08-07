import assert from "node:assert/strict";
import path from "node:path";
import test from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(currentDir, "../..");
const transformersModulePath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/api/photon-workspace.transformers.ts",
);
const schemasModulePath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/api/photon-workspace.schemas.ts",
);
const serviceModulePath = path.resolve(
  repoRoot,
  "nextjs/node_modules/@init/photon-nextjs/src/api/photon-workspace.service.ts",
);

type WorkspaceTransformerModule =
  typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/api/photon-workspace.transformers.ts");
type WorkspaceSchemasModule =
  typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/api/photon-workspace.schemas.ts");
type WorkspaceServiceModule =
  typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/api/photon-workspace.service.ts");

const loadTransformersModule = async () =>
  import(
    pathToFileURL(transformersModulePath).href
  ) as Promise<WorkspaceTransformerModule>;
const loadSchemasModule = async () =>
  import(
    pathToFileURL(schemasModulePath).href
  ) as Promise<WorkspaceSchemasModule>;
const loadServiceModule = async () =>
  import(
    pathToFileURL(serviceModulePath).href
  ) as Promise<WorkspaceServiceModule>;

const createWorkspaceTransport = (
  postHandler: (url: string) => { data: unknown },
) => ({
  get: async () => ({ data: {} }),
  put: async () => ({ data: {} }),
  post: async (url: string) => postHandler(url),
});

test("workspace selection params normalize branch defaults and omit empty selections", async () => {
  const { resolveWorkspaceSelectionParams } = await loadTransformersModule();

  assert.equal(resolveWorkspaceSelectionParams(null), undefined);
  assert.deepEqual(
    resolveWorkspaceSelectionParams({
      profileId: "profile-1",
      revisionId: "rev-2",
    }),
    {
      profileId: "profile-1",
      branch: "main",
      revisionId: "rev-2",
    },
  );
});

test("workspace dashboard transformer keeps readonly descriptor and nullable ids normalized", async () => {
  const { toWorkspaceDashboard } = await loadTransformersModule();
  const { workspaceDashboardResponseSchema } = await loadSchemasModule();
  const rawDashboard = workspaceDashboardResponseSchema.parse({
    activeWorkspace: {
      profileId: "profile-1",
      branch: "main",
      revisionId: null,
      readonly: false,
    },
    profiles: [
      {
        id: "profile-1",
        key: "profile-1",
        name: "Primary",
        status: "active",
        activeBranch: "main",
        activeRevisionId: null,
        source: {
          type: "preset",
          sourceId: "preset-a",
          sourceRevisionId: null,
        },
        sourceLabel: "Preset A",
        branchPolicies: {
          mainLocked: true,
          mainDirectWritePolicy: "forbidden",
        },
        createdAt: null,
        updatedAt: null,
      },
    ],
    workspace: {
      profileId: "profile-1",
      branch: "main",
      revisionId: "rev-3",
      readonly: true,
    },
    capabilities: {
      canEdit: true,
      canCommit: false,
      canBranch: true,
      canMerge: true,
      canEditMain: false,
      isReadonlyRevision: true,
      isMainLocked: true,
    },
    profile: {
      id: "profile-1",
      key: "profile-1",
      name: "Primary",
      status: "active",
      activeBranch: "main",
      activeRevisionId: null,
      source: {
        type: "preset",
        sourceId: "preset-a",
        sourceRevisionId: null,
      },
      sourceLabel: "Preset A",
      branchPolicies: {
        mainLocked: true,
        mainDirectWritePolicy: "forbidden",
      },
      createdAt: null,
      updatedAt: null,
    },
    branch: {
      id: "branch-main",
      profileId: "profile-1",
      name: "main",
      headRevisionId: "rev-4",
      createdFromRevisionId: null,
      createdBy: {
        id: "user-1",
        type: "user",
        label: "Admin",
        email: null,
      },
      createdAt: null,
      isMain: true,
      isLocked: true,
      directWritePolicy: "forbidden",
    },
    revision: {
      id: "rev-3",
      branch: "main",
      parents: ["rev-2"],
      message: "Detached review",
      createdAt: null,
      actor: {
        id: "user-1",
        type: "user",
        label: "Admin",
        email: null,
      },
      treeHash: null,
      changeSummary: [],
    },
    history: [],
    branches: [],
    branchPolicy: {
      isMainBranch: true,
      isLocked: true,
      directWritePolicy: "forbidden",
      lockReason: "Protected branch",
      lockedAt: null,
      lockedBy: {
        id: "user-1",
        type: "user",
        label: "Admin",
        email: null,
      },
    },
    currentPresetId: "preset-a",
  });
  const dashboard = toWorkspaceDashboard(rawDashboard);

  assert.equal(dashboard.workspace?.ref.readonly, true);
  assert.equal(dashboard.workspace?.headRevisionId, "rev-4");
  assert.equal(dashboard.workspace?.readonlyReason, "revision");
  assert.equal(dashboard.profile?.activeRevisionId, null);
  assert.equal(dashboard.currentPresetId, "preset-a");
});

test("workspace dashboard schema accepts current Laravel profile payload defaults", async () => {
  const { toWorkspaceDashboard } = await loadTransformersModule();
  const { workspaceDashboardResponseSchema } = await loadSchemasModule();
  const rawDashboard = workspaceDashboardResponseSchema.parse({
    workspace: {
      profileId: "profile-draft",
      branch: "main",
      revisionId: "rev-head",
      headRevisionId: "rev-head",
      readonly: false,
    },
    profile: {
      id: "profile-draft",
      key: null,
      name: "Draft Profile",
      status: "draft",
      activeBranch: "main",
      source: {
        type: "blank",
      },
      branchPolicies: {
        mainLocked: false,
      },
    },
    branch: {
      id: "branch-main",
      profileId: "profile-draft",
      name: "main",
      headRevisionId: "rev-head",
      createdFromRevisionId: "rev-head",
      isMain: true,
      isLocked: false,
      directWritePolicy: "allow",
    },
    revision: {
      id: "rev-head",
      branch: "main",
      parents: [],
      message: "Initial profile revision",
      actor: {
        id: "system",
        type: "system",
        label: "System",
      },
      changeSummary: {
        created: true,
      },
      treeHash: null,
    },
    capabilities: {
      canEdit: true,
      canCommit: true,
      canBranch: true,
      canMerge: true,
      canEditMain: true,
      isReadonlyRevision: false,
      isMainLocked: false,
    },
  });
  const dashboard = toWorkspaceDashboard(rawDashboard);

  assert.equal(dashboard.profile?.key, "profile-draft");
  assert.equal(dashboard.profile?.status, "draft");
  assert.equal(
    dashboard.profile?.branchPolicies.mainDirectWritePolicy,
    "allowed",
  );
  assert.equal(dashboard.branch?.directWritePolicy, "allowed");
  assert.equal(dashboard.workspace?.headRevisionId, "rev-head");
  assert.equal(dashboard.workspace?.ref.revisionId, undefined);
  assert.equal(dashboard.workspace?.ref.readonly, false);
  assert.deepEqual(dashboard.revision?.changeSummary, []);
});

test("workspace service normalizes merge preview ids consistently for preview and apply", async () => {
  const { createPhotonWorkspaceService } = await loadServiceModule();
  const workspaceService = createPhotonWorkspaceService(
    createWorkspaceTransport((url) => {
      if (url.endsWith("/merge-preview")) {
        return {
          data: {
            preview: {
              mergeBaseRevisionId: "rev-base",
              conflicts: [],
              autoResolved: [],
              cleanChanges: [],
            },
          },
        };
      }

      if (url.endsWith("/merge")) {
        return {
          data: {
            workspace: {
              activeWorkspace: {
                profileId: "profile-1",
                branch: "main",
                revisionId: null,
                readonly: false,
              },
              profiles: [],
              workspace: {
                profileId: "profile-1",
                branch: "main",
                revisionId: null,
                readonly: false,
              },
              capabilities: {
                canEdit: true,
                canCommit: true,
                canBranch: true,
                canMerge: true,
                canEditMain: true,
                isReadonlyRevision: false,
                isMainLocked: false,
              },
              profile: null,
              branch: null,
              revision: null,
              history: [],
              branches: [],
              branchPolicy: null,
              currentPresetId: null,
            },
            preview: {
              mergeBaseRevisionId: "rev-base",
              sourceHeadRevisionId: undefined,
              targetHeadRevisionId: null,
              conflicts: [],
              autoResolved: [],
              cleanChanges: [],
            },
            revision: {
              id: "rev-merged",
              branch: "main",
              parents: ["rev-a", "rev-b"],
              message: "Merge feature into main",
              createdAt: null,
              actor: {
                id: "user-1",
                type: "user",
                label: "Admin",
                email: null,
              },
              changeSummary: [],
              treeHash: null,
            },
          },
        };
      }

      throw new Error(`Unexpected URL: ${url}`);
    }),
  );

  const preview = await workspaceService.previewMerge("profile-1", {
    sourceBranch: "feature",
    targetBranch: "main",
  });
  const applied = await workspaceService.applyMerge("profile-1", {
    sourceBranch: "feature",
    targetBranch: "main",
    strategy: "take_newest_change",
  });

  assert.deepEqual(preview, {
    mergeBaseRevisionId: "rev-base",
    sourceHeadRevisionId: null,
    targetHeadRevisionId: null,
    conflicts: [],
    autoResolved: [],
    cleanChanges: [],
  });
  assert.deepEqual(applied.preview, preview);
  assert.equal(applied.revision.id, "rev-merged");
  assert.equal(applied.workspace.currentPresetId, null);
});

test("workspace service preserves object-shaped merge change summaries accepted by the schema", async () => {
  const { createPhotonWorkspaceService } = await loadServiceModule();
  const workspaceService = createPhotonWorkspaceService(
    createWorkspaceTransport((url) => {
      if (!url.endsWith("/merge")) {
        throw new Error(`Unexpected URL: ${url}`);
      }

      return {
        data: {
          workspace: {
            activeWorkspace: {
              profileId: "profile-1",
              branch: "main",
              revisionId: null,
              readonly: false,
            },
            profiles: [],
            workspace: {
              profileId: "profile-1",
              branch: "main",
              revisionId: null,
              readonly: false,
            },
            capabilities: {
              canEdit: true,
              canCommit: true,
              canBranch: true,
              canMerge: true,
              canEditMain: true,
              isReadonlyRevision: false,
              isMainLocked: false,
            },
            profile: null,
            branch: null,
            revision: null,
            history: [],
            branches: [],
            branchPolicy: null,
            currentPresetId: null,
          },
          preview: {
            mergeBaseRevisionId: "rev-base",
            sourceHeadRevisionId: null,
            targetHeadRevisionId: null,
            conflicts: [],
            autoResolved: [],
            cleanChanges: [],
          },
          revision: {
            id: "rev-merged",
            branch: "main",
            parents: ["rev-a", "rev-b"],
            message: "Merge feature into main",
            createdAt: null,
            actor: {
              id: "user-1",
              type: "user",
              label: "Admin",
              email: null,
            },
            changeSummary: {
              feature: {
                path: "pages.home.seo.title",
                action: "updated",
                label: "Home title",
              },
            },
            treeHash: null,
          },
        },
      };
    }),
  );

  const applied = await workspaceService.applyMerge("profile-1", {
    sourceBranch: "feature",
    targetBranch: "main",
    strategy: "take_newest_change",
  });

  assert.deepEqual(applied.revision.changeSummary, [
    {
      path: "pages.home.seo.title",
      action: "updated",
      label: "Home title",
    },
  ]);
});
