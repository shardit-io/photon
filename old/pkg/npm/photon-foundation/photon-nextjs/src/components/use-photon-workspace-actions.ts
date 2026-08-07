"use client";

import type { PhotonInteractionSurfaceDefinition } from "@init/photon";
import { collectPhotonProfileSeedSiteSettings } from "@init/photon/shared";
import { toast } from "sonner";
import type {
	PhotonWorkspaceDashboard,
	PhotonWorkspaceManualResolution,
	PhotonWorkspaceMergePreview,
	PhotonWorkspaceSelection,
} from "../api/photon-workspace.models";
import type { PhotonWorkspaceService } from "../api/photon-workspace.service";
import type {
	PhotonWorkspaceCreateProfileInput,
	PhotonWorkspaceMergeHeadExpectation,
	PhotonWorkspaceMergeStrategy,
} from "../api/photon-workspace.types";
import { buildPhotonSdkWorkspaceSelection } from "../helpers/page-helpers";
import type { PhotonSdkStarterProfileTreeFactory } from "../sdk-types";

type UsePhotonWorkspaceActionsInput = {
	contentLocale: string;
	currentSelection: null | PhotonWorkspaceSelection;
	workspaceDashboard: null | PhotonWorkspaceDashboard;
	setWorkspaceDashboard: (
		dashboard: null | PhotonWorkspaceDashboard,
	) => void;
	updateWorkspaceSelection: (
		selection: PhotonWorkspaceSelection,
	) => void | Promise<void>;
	refreshWorkspaceDashboard: (
		selection?: null | Partial<PhotonWorkspaceSelection>,
	) => Promise<null | PhotonWorkspaceDashboard>;
	workspaceService: PhotonWorkspaceService;
	createProfileTree: PhotonSdkStarterProfileTreeFactory;
	/**
	 * Interaction surfaces whose defaults should be materialized into
	 * the new profile's `site.settings` at creation time. The seed is
	 * computed via `collectPhotonProfileSeedSiteSettings` and merged
	 * into `tree.site.settings` before POSTing — Laravel persists the
	 * tree as-is, so the new profile resolves with DB-backed values
	 * from the very first request.
	 */
	seedInteractionSurfaces?: readonly PhotonInteractionSurfaceDefinition[];
};

const mergeProfileSeedIntoTree = (
	tree: Record<string, unknown> | undefined,
	seedInteractionSurfaces:
		| readonly PhotonInteractionSurfaceDefinition[]
		| undefined,
): Record<string, unknown> | undefined => {
	if (!seedInteractionSurfaces || seedInteractionSurfaces.length === 0) {
		return tree;
	}

	const seed = collectPhotonProfileSeedSiteSettings({
		interactionSurfaces: seedInteractionSurfaces,
	});

	if (!seed) {
		return tree;
	}

	const baseTree = (tree ?? {}) as Record<string, unknown>;
	const baseSite =
		(baseTree.site as Record<string, unknown> | undefined) ?? {};
	const baseSettings =
		(baseSite.settings as Record<string, unknown> | undefined) ?? {};

	const nextSettings: Record<string, unknown> = { ...baseSettings };

	if (seed.interactionSurfaces) {
		const existing =
			(nextSettings.interactionSurfaces as
				| { instances?: Record<string, unknown> }
				| undefined) ?? {};
		nextSettings.interactionSurfaces = {
			...existing,
			instances: {
				...(seed.interactionSurfaces.instances ?? {}),
				...(existing.instances ?? {}),
			},
		};
	}

	if (seed.interactions) {
		const existing =
			(nextSettings.interactions as
				| { canvasStageOverrides?: Record<string, unknown> }
				| undefined) ?? {};
		nextSettings.interactions = {
			...existing,
			canvasStageOverrides: {
				...(seed.interactions.canvasStageOverrides ?? {}),
				...(existing.canvasStageOverrides ?? {}),
			},
		};
	}

	return {
		...baseTree,
		site: {
			...baseSite,
			settings: nextSettings,
		},
	};
};

export const usePhotonWorkspaceActions = ({
	contentLocale,
	currentSelection,
	workspaceDashboard,
	setWorkspaceDashboard,
	updateWorkspaceSelection,
	refreshWorkspaceDashboard,
	workspaceService,
	createProfileTree,
	seedInteractionSurfaces,
}: UsePhotonWorkspaceActionsInput) => ({
	onSelectionChange: async (selection: PhotonWorkspaceSelection) => {
		await updateWorkspaceSelection(selection);
		await refreshWorkspaceDashboard(selection);
	},
	onActivateProfile: async (profileId: string) => {
		const result = await workspaceService.activateProfile(profileId);
		const nextSelection = {
			profileId: result.projection.profileId,
			branch: result.projection.branch,
			revisionId: result.projection.revisionId ?? null,
		};
		await updateWorkspaceSelection(nextSelection);
		const refreshedWorkspace = await refreshWorkspaceDashboard(nextSelection);
		setWorkspaceDashboard(refreshedWorkspace ?? result.workspace);
		toast.success("Active profile updated");
	},
	onToggleMainBranchLock: async (profileId: string, locked: boolean) => {
		const result = await workspaceService.setMainBranchLocked(
			profileId,
			locked,
		);
		setWorkspaceDashboard(result.workspace);
		toast.success(locked ? "Main branch locked" : "Main branch unlocked");
	},
	onCreateBranch: async ({
		profileId,
		name,
		fromRevisionId,
	}: {
		profileId: string;
		name: string;
		fromRevisionId?: string;
	}) => {
		if (!name.trim()) {
			toast.error("Branch name is required");
			return;
		}

		const result = await workspaceService.createBranch(profileId, {
			name,
			...(fromRevisionId ? { fromRevisionId } : {}),
		});
		setWorkspaceDashboard(result.workspace);
		await updateWorkspaceSelection({
			profileId,
			branch: result.branch.name,
			revisionId: null,
		});
		toast.success(`Branch ${result.branch.name} created`);
	},
	onCreateProfile: async (input: PhotonWorkspaceCreateProfileInput) => {
		const baseTree =
			input.source.type === "clone-profile"
				? undefined
				: createProfileTree(contentLocale, input.source);
		// Bake the interaction-surface defaults into the seed tree so
		// the new profile resolves with DB-backed values from the very
		// first request — no in-code fallback at runtime.
		const tree = mergeProfileSeedIntoTree(baseTree, seedInteractionSurfaces);
		const result = await workspaceService.createProfile({
			name: input.name,
			activate: input.activate,
			source: input.source,
			...(tree ? { tree } : {}),
		});
		setWorkspaceDashboard(result.workspace);
		const createdWorkspaceSelection = buildPhotonSdkWorkspaceSelection(
			result.workspace.workspace,
		) ?? {
			profileId: result.profile.id,
			branch: result.branch.name,
			revisionId: null,
		};
		const nextSelection = {
			...createdWorkspaceSelection,
			branch: createdWorkspaceSelection.branch || result.branch.name,
			revisionId: null,
		};
		await updateWorkspaceSelection(nextSelection);
		toast.success(`Profile ${result.profile.name} created`);
	},
	onPreviewMerge: async (
		sourceBranch: string,
		targetBranch: string,
		strategy: PhotonWorkspaceMergeStrategy,
		manualResolutions?: Record<string, PhotonWorkspaceManualResolution>,
	): Promise<PhotonWorkspaceMergePreview> => {
		if (!currentSelection) {
			return {
				mergeBaseRevisionId: null,
				sourceHeadRevisionId: null,
				targetHeadRevisionId: null,
				conflicts: [],
				autoResolved: [],
				cleanChanges: [],
			};
		}

		try {
			const preview = await workspaceService.previewMerge(
				currentSelection.profileId,
				{
					sourceBranch,
					targetBranch,
					strategy,
					manualResolutions,
				},
			);
			toast.success(
				preview.conflicts.length === 0
					? "Merge preview is clean"
					: `${preview.conflicts.length} conflict(s) detected`,
			);

			return preview;
		} catch (error) {
			toast.error(
				error instanceof Error ? error.message : "Unable to preview merge",
			);
			throw error;
		}
	},
	onApplyMerge: async (
		sourceBranch: string,
		targetBranch: string,
		strategy: PhotonWorkspaceMergeStrategy,
		manualResolutions: Record<string, PhotonWorkspaceManualResolution>,
		headExpectation?: PhotonWorkspaceMergeHeadExpectation,
	) => {
		if (!currentSelection) {
			return;
		}

		try {
			const result = await workspaceService.applyMerge(
				currentSelection.profileId,
				{
					sourceBranch,
					targetBranch,
					strategy,
					manualResolutions,
					...(headExpectation?.expectedSourceHeadRevisionId
						? {
								expectedSourceHeadRevisionId:
									headExpectation.expectedSourceHeadRevisionId,
							}
						: {}),
					...(headExpectation?.expectedTargetHeadRevisionId
						? {
								expectedTargetHeadRevisionId:
									headExpectation.expectedTargetHeadRevisionId,
							}
						: {}),
					message: `Merge ${sourceBranch} into ${targetBranch}`,
				},
			);
			setWorkspaceDashboard(result.workspace);
			await updateWorkspaceSelection({
				profileId: currentSelection.profileId,
				branch: targetBranch,
				revisionId: null,
			});
			toast.success(`Merged ${sourceBranch} into ${targetBranch}`);
		} catch (error) {
			await refreshWorkspaceDashboard(currentSelection);
			toast.error(
				error instanceof Error ? error.message : "Unable to apply merge",
			);
		}
	},
});

export type PhotonWorkspaceActions = ReturnType<
	typeof usePhotonWorkspaceActions
>;
