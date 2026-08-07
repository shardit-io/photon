import {
	normalizePhotonWorkspaceCapabilities,
	normalizePhotonWorkspaceDescriptor,
} from "@init/photon/shared";
import type {
	PhotonWorkspaceBranchPolicy,
	PhotonWorkspaceBranchSummary,
	PhotonWorkspaceDashboard,
	PhotonWorkspaceProfileSummary,
	PhotonWorkspaceRevisionSummary,
	PhotonWorkspaceSelection,
} from "./photon-workspace.models";
import type {
	WorkspaceBranchPolicyResponse,
	WorkspaceBranchSummaryResponse,
	WorkspaceDashboardResponse,
	WorkspaceProfileSummaryResponse,
	WorkspaceRefResponse,
	WorkspaceRevisionSummaryResponse,
} from "./photon-workspace.schemas";

const toWorkspaceDescriptor = (
	rawWorkspace?: null | WorkspaceRefResponse,
	profile?: null | PhotonWorkspaceProfileSummary,
	branch?: null | PhotonWorkspaceBranchSummary,
	revision?: null | PhotonWorkspaceRevisionSummary,
	branchPolicy?: null | PhotonWorkspaceBranchPolicy,
) => {
	if (!rawWorkspace) {
		return null;
	}

	return normalizePhotonWorkspaceDescriptor({
		ref: {
			profileId: rawWorkspace.profileId,
			branch: rawWorkspace.branch,
			revisionId: rawWorkspace.readonly
				? (rawWorkspace.revisionId ?? undefined)
				: undefined,
			readonly: Boolean(rawWorkspace.readonly),
		},
		headRevisionId:
			rawWorkspace.headRevisionId ??
			branch?.headRevisionId ??
			rawWorkspace.revisionId ??
			null,
		profileName: profile?.name ?? null,
		branchLabel: branch?.name ?? rawWorkspace.branch,
		revisionLabel:
			Boolean(rawWorkspace.readonly) || rawWorkspace.revisionId
				? (revision?.message ?? null)
				: null,
		readonlyReason: rawWorkspace.readonly
			? "revision"
			: branchPolicy?.isLocked
				? "branch-lock"
				: branchPolicy?.directWritePolicy === "forbidden"
					? "policy"
					: null,
	});
};

const toProfileSummary = (
	profile: WorkspaceProfileSummaryResponse,
): PhotonWorkspaceProfileSummary => ({
	...profile,
	key: profile.key ?? profile.id,
	activeRevisionId: profile.activeRevisionId ?? null,
	source: {
		...profile.source,
		sourceId: profile.source.sourceId ?? null,
		sourceRevisionId: profile.source.sourceRevisionId ?? null,
	},
	sourceLabel: profile.sourceLabel ?? null,
	createdAt: profile.createdAt ?? null,
	updatedAt: profile.updatedAt ?? null,
});

const toBranchSummary = (
	branch: WorkspaceBranchSummaryResponse,
): PhotonWorkspaceBranchSummary => ({
	...branch,
	headRevisionId: branch.headRevisionId ?? null,
	createdFromRevisionId: branch.createdFromRevisionId ?? null,
	createdAt: branch.createdAt ?? null,
});

export const toRevisionSummary = (
	revision: WorkspaceRevisionSummaryResponse,
): PhotonWorkspaceRevisionSummary => ({
	...revision,
	actor: {
		id: revision.actor.id ?? "system",
		type: revision.actor.type ?? "system",
		label: revision.actor.label ?? "System",
		...(revision.actor.email !== undefined
			? { email: revision.actor.email ?? null }
			: {}),
	},
	createdAt: revision.createdAt ?? null,
	treeHash: revision.treeHash ?? null,
});

export const toWorkspaceDashboard = (
	raw: WorkspaceDashboardResponse,
): PhotonWorkspaceDashboard => {
	const profile = raw.profile ? toProfileSummary(raw.profile) : null;
	const branch = raw.branch ? toBranchSummary(raw.branch) : null;
	const revision = raw.revision ? toRevisionSummary(raw.revision) : null;
	const branchPolicy: null | WorkspaceBranchPolicyResponse =
		raw.branchPolicy ?? null;

	return {
		activeWorkspace: toWorkspaceDescriptor(raw.activeWorkspace ?? null),
		profiles: raw.profiles.map(toProfileSummary),
		workspace: toWorkspaceDescriptor(
			raw.workspace ?? null,
			profile,
			branch,
			revision,
			branchPolicy,
		),
		capabilities: raw.capabilities
			? normalizePhotonWorkspaceCapabilities(raw.capabilities)
			: null,
		profile,
		branch,
		revision,
		history: raw.history.map(toRevisionSummary),
		branches: raw.branches.map(toBranchSummary),
		branchPolicy,
		currentPresetId: raw.currentPresetId ?? null,
	};
};

export const resolveWorkspaceSelectionParams = (
	selection?: null | Partial<PhotonWorkspaceSelection>,
) => {
	if (!selection?.profileId) {
		return undefined;
	}

	return {
		profileId: selection.profileId,
		branch: selection.branch ?? "main",
		...(selection.revisionId ? { revisionId: selection.revisionId } : {}),
	};
};
