import type { PhotonApiTransport } from "./photon.service";
import type {
	PhotonWorkspaceApplyMergeResult,
	PhotonWorkspaceDashboard,
	PhotonWorkspaceManualResolution,
	PhotonWorkspaceMergePreview,
	PhotonWorkspaceSelection,
} from "./photon-workspace.models";
import {
	activateProfileResponseSchema,
	applyMergeResponseSchema,
	createBranchResponseSchema,
	createProfileResponseSchema,
	lockMainBranchResponseSchema,
	previewMergeResponseSchema,
	workspaceDashboardResponseSchema,
} from "./photon-workspace.schemas";
import {
	resolveWorkspaceSelectionParams,
	toWorkspaceDashboard,
} from "./photon-workspace.transformers";
import type {
	PhotonWorkspaceCreateProfileInput,
	PhotonWorkspaceMergeHeadExpectation,
	PhotonWorkspaceMergeStrategy,
} from "./photon-workspace.types";

export type * from "./photon-workspace.models";
export type * from "./photon-workspace.types";

const normalizeMergePreview = (
	preview: Awaited<
		ReturnType<typeof previewMergeResponseSchema.parse>
	>["preview"],
): PhotonWorkspaceMergePreview => ({
	mergeBaseRevisionId: preview.mergeBaseRevisionId ?? null,
	sourceHeadRevisionId: preview.sourceHeadRevisionId ?? null,
	targetHeadRevisionId: preview.targetHeadRevisionId ?? null,
	conflicts: preview.conflicts,
	autoResolved: preview.autoResolved,
	cleanChanges: preview.cleanChanges,
});

export type PhotonWorkspaceService = ReturnType<
	typeof createPhotonWorkspaceService
>;

export const createPhotonWorkspaceService = (
	transport: PhotonApiTransport,
	config?: {
		profilesPrefix?: string;
	},
) => ({
	async resolveDashboard(
		selection?: null | Partial<PhotonWorkspaceSelection>,
	): Promise<PhotonWorkspaceDashboard> {
		const response = await transport.get(
			`${config?.profilesPrefix ?? "/photon-profiles/v1"}/workspace`,
			{
				params: resolveWorkspaceSelectionParams(selection),
			},
		);

		return toWorkspaceDashboard(
			workspaceDashboardResponseSchema.parse(response.data),
		);
	},
	async createProfile(
		input: PhotonWorkspaceCreateProfileInput & {
			key?: string;
			activate?: boolean;
			tree?: Record<string, unknown>;
		},
	) {
		const response = await transport.post(
			`${config?.profilesPrefix ?? "/photon-profiles/v1"}/profiles`,
			{
				name: input.name,
				...(input.key ? { key: input.key } : {}),
				...(input.activate !== undefined ? { activate: input.activate } : {}),
				source: input.source,
				...(input.tree ? { tree: input.tree } : {}),
			},
		);
		const parsed = createProfileResponseSchema.parse(response.data);

		return {
			profile: parsed.profile,
			branch: parsed.branch,
			initialRevision: parsed.initialRevision,
			workspace: toWorkspaceDashboard(parsed.workspace),
		};
	},
	async activateProfile(profileId: string) {
		const response = await transport.post(
			`${config?.profilesPrefix ?? "/photon-profiles/v1"}/profiles/${encodeURIComponent(profileId)}/activate`,
		);
		const parsed = activateProfileResponseSchema.parse(response.data);

		return {
			projection: parsed.projection,
			workspace: toWorkspaceDashboard(parsed.workspace),
		};
	},
	async setMainBranchLocked(profileId: string, locked: boolean) {
		const response = await transport.put(
			`${config?.profilesPrefix ?? "/photon-profiles/v1"}/profiles/${encodeURIComponent(profileId)}/main-lock`,
			{ locked },
		);
		const parsed = lockMainBranchResponseSchema.parse(response.data);

		return {
			branch: parsed.branch,
			workspace: toWorkspaceDashboard(parsed.workspace),
		};
	},
	async createBranch(
		profileId: string,
		input: {
			name: string;
			fromRevisionId?: string;
		},
	) {
		const response = await transport.post(
			`${config?.profilesPrefix ?? "/photon-profiles/v1"}/profiles/${encodeURIComponent(profileId)}/branches`,
			{
				name: input.name,
				...(input.fromRevisionId
					? { fromRevisionId: input.fromRevisionId }
					: {}),
			},
		);
		const parsed = createBranchResponseSchema.parse(response.data);

		return {
			branch: parsed.branch,
			workspace: toWorkspaceDashboard(parsed.workspace),
		};
	},
	async previewMerge(
		profileId: string,
		input: {
			sourceBranch: string;
			targetBranch: string;
			strategy?: PhotonWorkspaceMergeStrategy;
			manualResolutions?: Record<
				string,
				PhotonWorkspaceManualResolution
			>;
		},
	) {
		const response = await transport.post(
			`${config?.profilesPrefix ?? "/photon-profiles/v1"}/profiles/${encodeURIComponent(profileId)}/merge-preview`,
			{
				sourceBranch: input.sourceBranch,
				targetBranch: input.targetBranch,
				...(input.strategy ? { strategy: input.strategy } : {}),
				...(input.manualResolutions
					? { manualResolutions: input.manualResolutions }
					: {}),
			},
		);

		return normalizeMergePreview(
			previewMergeResponseSchema.parse(response.data).preview,
		);
	},
	async applyMerge(
		profileId: string,
		input: {
			sourceBranch: string;
			targetBranch: string;
			strategy: PhotonWorkspaceMergeStrategy;
			manualResolutions?: Record<
				string,
				PhotonWorkspaceManualResolution
			>;
			message?: string;
		} & PhotonWorkspaceMergeHeadExpectation,
	): Promise<PhotonWorkspaceApplyMergeResult> {
		const response = await transport.post(
			`${config?.profilesPrefix ?? "/photon-profiles/v1"}/profiles/${encodeURIComponent(profileId)}/merge`,
			{
				sourceBranch: input.sourceBranch,
				targetBranch: input.targetBranch,
				strategy: input.strategy,
				...(input.manualResolutions
					? { manualResolutions: input.manualResolutions }
					: {}),
				...(input.expectedSourceHeadRevisionId
					? {
							expectedSourceHeadRevisionId: input.expectedSourceHeadRevisionId,
						}
					: {}),
				...(input.expectedTargetHeadRevisionId
					? {
							expectedTargetHeadRevisionId: input.expectedTargetHeadRevisionId,
						}
					: {}),
				...(input.message ? { message: input.message } : {}),
			},
		);
		const parsed = applyMergeResponseSchema.parse(response.data);

		return {
			workspace: toWorkspaceDashboard(parsed.workspace),
			preview: normalizeMergePreview(parsed.preview),
			revision: {
				id: parsed.revision.id,
				branch: parsed.revision.branch,
				parents: parsed.revision.parents ?? [],
				message: parsed.revision.message,
				createdAt: parsed.revision.createdAt ?? null,
				actor: {
					id: parsed.revision.actor.id ?? "system",
					type: parsed.revision.actor.type ?? "system",
					label: parsed.revision.actor.label ?? "System",
					...(parsed.revision.actor.email !== undefined
						? { email: parsed.revision.actor.email ?? null }
						: {}),
				},
				treeHash: parsed.revision.treeHash ?? null,
				changeSummary: parsed.revision.changeSummary,
			},
		};
	},
});
