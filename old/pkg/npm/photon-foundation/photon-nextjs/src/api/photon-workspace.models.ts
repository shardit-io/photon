import type {
	PhotonWorkspaceCapabilities,
	PhotonWorkspaceDescriptor,
} from "@init/photon";

export type PhotonWorkspaceSelection = {
	profileId: string;
	branch: string;
	revisionId: null | string;
};

export type PhotonWorkspaceManualResolution =
	| { kind: "source" }
	| { kind: "target" }
	| { kind: "delete" }
	| {
			kind: "manual";
			value: unknown;
	  };

export type PhotonWorkspaceConflict = {
	path: string;
	nodeType: string;
	baseValue: unknown;
	sourceValue: unknown;
	targetValue: unknown;
	sourceRevisionId?: null | string;
	targetRevisionId?: null | string;
	resolution?: null | {
		kind: string;
		value: unknown;
	};
};

export type PhotonWorkspaceBranchSummary = {
	id: string;
	profileId: string;
	name: string;
	headRevisionId: null | string;
	createdFromRevisionId: null | string;
	createdBy: {
		id?: string;
		type?: string;
		label?: string;
		email?: null | string;
	};
	createdAt: null | string;
	isMain: boolean;
	isLocked: boolean;
	directWritePolicy: "allowed" | "forbidden";
};

export type PhotonWorkspaceRevisionSummary = {
	id: string;
	branch: string;
	parents: string[];
	message: string;
	createdAt: null | string;
	actor: {
		id: string;
		type: string;
		label: string;
		email?: null | string;
	};
	treeHash: null | string;
	changeSummary: Array<{
		path: string;
		action: "added" | "updated" | "removed" | "moved" | "conflicted";
		label?: string;
	}>;
};

export type PhotonWorkspaceProfileSummary = {
	id: string;
	key: string;
	name: string;
	status: "active" | "draft" | "inactive";
	activeBranch: string;
	activeRevisionId: null | string;
	source: {
		type: "blank" | "preset" | "template" | "clone-profile";
		sourceId?: null | string;
		sourceRevisionId?: null | string;
	};
	sourceLabel?: null | string;
	branchPolicies: {
		mainLocked: boolean;
		mainDirectWritePolicy: "allowed" | "forbidden";
	};
	createdAt: null | string;
	updatedAt: null | string;
};

export type PhotonWorkspaceBranchPolicy = {
	isMainBranch: boolean;
	isLocked: boolean;
	directWritePolicy: "allowed" | "forbidden";
	lockReason?: null | string;
	lockedAt?: null | string;
	lockedBy?: null | {
		id: string;
		type: string;
		label: string;
		email?: null | string;
	};
};

export type PhotonWorkspaceDashboard = {
	activeWorkspace: null | PhotonWorkspaceDescriptor;
	profiles: PhotonWorkspaceProfileSummary[];
	workspace: null | PhotonWorkspaceDescriptor;
	capabilities: null | PhotonWorkspaceCapabilities;
	profile: null | PhotonWorkspaceProfileSummary;
	branch: null | PhotonWorkspaceBranchSummary;
	revision: null | PhotonWorkspaceRevisionSummary;
	history: PhotonWorkspaceRevisionSummary[];
	branches: PhotonWorkspaceBranchSummary[];
	branchPolicy: null | PhotonWorkspaceBranchPolicy;
	currentPresetId?: null | string;
};

export type PhotonWorkspaceMergePreview = {
	mergeBaseRevisionId: null | string;
	sourceHeadRevisionId: null | string;
	targetHeadRevisionId: null | string;
	conflicts: PhotonWorkspaceConflict[];
	autoResolved: Array<{
		path: string;
		nodeType: string;
		change: "added" | "updated" | "removed";
		sourceRevisionId?: null | string;
		targetRevisionId?: null | string;
	}>;
	cleanChanges: Array<{
		path: string;
		nodeType: string;
		change: "added" | "updated" | "removed";
		sourceRevisionId?: null | string;
		targetRevisionId?: null | string;
	}>;
};

export type PhotonWorkspaceApplyMergeResult = {
	workspace: PhotonWorkspaceDashboard;
	preview: PhotonWorkspaceMergePreview;
	revision: PhotonWorkspaceRevisionSummary;
};
