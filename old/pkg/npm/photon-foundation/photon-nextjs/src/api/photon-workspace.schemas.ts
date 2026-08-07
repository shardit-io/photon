import z from "zod";

const normalizeEmptyPhpArrayToRecord = (value: unknown) =>
	Array.isArray(value) && value.length === 0 ? {} : value;

const normalizeRevisionChangeSummary = (value: unknown) => {
	const normalizeItems = (items: unknown[]) =>
		items.filter(
			(item) =>
				item !== null && typeof item === "object" && !Array.isArray(item),
		);

	if (value && typeof value === "object") {
		return normalizeItems(Array.isArray(value) ? value : Object.values(value));
	}

	return value;
};

const directWritePolicySchema = z
	.enum(["allow", "allowed", "deny", "denied", "forbid", "forbidden"])
	.transform((value) =>
		value === "deny" ||
		value === "denied" ||
		value === "forbid" ||
		value === "forbidden"
			? "forbidden"
			: "allowed",
	);

const actorSchema = z.object({
	id: z.string(),
	type: z.string(),
	label: z.string(),
	email: z.string().nullable().optional(),
});

export const workspaceRefSchema = z.object({
	profileId: z.string(),
	branch: z.string(),
	revisionId: z.string().nullable().optional(),
	headRevisionId: z.string().nullable().optional(),
	readonly: z.boolean().optional(),
});

export const branchPolicySchema = z.object({
	isMainBranch: z.boolean(),
	isLocked: z.boolean(),
	directWritePolicy: directWritePolicySchema.default("allowed"),
	lockReason: z.string().nullable().optional(),
	lockedAt: z.string().nullable().optional(),
	lockedBy: actorSchema.nullable().optional(),
});

const revisionChangeItemSchema = z.object({
	path: z.string(),
	action: z.enum(["added", "updated", "removed", "moved", "conflicted"]),
	label: z.string().optional(),
});

const revisionChangeSummarySchema = z.preprocess(
	normalizeRevisionChangeSummary,
	z.array(revisionChangeItemSchema).default([]),
);

export const revisionSummarySchema = z.object({
	id: z.string(),
	branch: z.string(),
	parents: z.array(z.string()).default([]),
	message: z.string(),
	createdAt: z.string().nullable().optional(),
	actor: actorSchema,
	treeHash: z.string().nullable().optional(),
	changeSummary: revisionChangeSummarySchema,
});

export const branchSummarySchema = z.object({
	id: z.string(),
	profileId: z.string(),
	name: z.string(),
	headRevisionId: z.string().nullable().optional(),
	createdFromRevisionId: z.string().nullable().optional(),
	createdBy: z.preprocess(
		normalizeEmptyPhpArrayToRecord,
		z
			.object({
				id: z.string().optional(),
				type: z.string().optional(),
				label: z.string().optional(),
				email: z.string().nullable().optional(),
			})
			.default({}),
	),
	createdAt: z.string().nullable().optional(),
	isMain: z.boolean(),
	isLocked: z.boolean(),
	directWritePolicy: directWritePolicySchema.default("allowed"),
});

export const profileSummarySchema = z.object({
	id: z.string(),
	key: z.string().nullable().optional(),
	name: z.string(),
	status: z.enum(["active", "inactive", "draft"]),
	activeBranch: z.string(),
	activeRevisionId: z.string().nullable().optional(),
	source: z.object({
		type: z.enum(["blank", "preset", "template", "clone-profile"]),
		sourceId: z.string().nullable().optional(),
		sourceRevisionId: z.string().nullable().optional(),
	}),
	sourceLabel: z.string().nullable().optional(),
	branchPolicies: z
		.object({
			mainLocked: z.boolean().default(false),
			mainDirectWritePolicy: directWritePolicySchema.default("allowed"),
		})
		.default({
			mainLocked: false,
			mainDirectWritePolicy: "allowed",
		}),
	createdAt: z.string().nullable().optional(),
	updatedAt: z.string().nullable().optional(),
});

export const capabilitiesSchema = z.object({
	canEdit: z.boolean(),
	canCommit: z.boolean(),
	canBranch: z.boolean(),
	canMerge: z.boolean(),
	canEditMain: z.boolean(),
	isReadonlyRevision: z.boolean(),
	isMainLocked: z.boolean(),
});

const diffItemSchema = z.object({
	path: z.string(),
	nodeType: z.string(),
	change: z.enum(["added", "updated", "removed"]),
	sourceRevisionId: z.string().nullable().optional(),
	targetRevisionId: z.string().nullable().optional(),
});

const mergeConflictSchema = z.object({
	path: z.string(),
	nodeType: z.string(),
	baseValue: z.unknown(),
	sourceValue: z.unknown(),
	targetValue: z.unknown(),
	sourceRevisionId: z.string().nullable().optional(),
	targetRevisionId: z.string().nullable().optional(),
	resolution: z
		.object({
			kind: z.string(),
			value: z.unknown(),
		})
		.nullable()
		.optional(),
});

export const mergePreviewSchema = z.object({
	mergeBaseRevisionId: z.string().nullable().optional(),
	sourceHeadRevisionId: z.string().nullable().optional(),
	targetHeadRevisionId: z.string().nullable().optional(),
	conflicts: z.array(mergeConflictSchema).default([]),
	autoResolved: z.array(diffItemSchema).default([]),
	cleanChanges: z.array(diffItemSchema).default([]),
});

export const workspaceDashboardResponseSchema = z.object({
	activeWorkspace: workspaceRefSchema.nullable().optional(),
	profiles: z.array(profileSummarySchema).default([]),
	workspace: workspaceRefSchema.nullable().optional(),
	capabilities: capabilitiesSchema.nullable().optional(),
	profile: profileSummarySchema.nullable().optional(),
	branch: branchSummarySchema.nullable().optional(),
	revision: revisionSummarySchema.nullable().optional(),
	history: z.array(revisionSummarySchema).default([]),
	branches: z.array(branchSummarySchema).default([]),
	branchPolicy: branchPolicySchema.nullable().optional(),
	currentPresetId: z.string().nullable().optional(),
});

export const createProfileResponseSchema = z.object({
	profile: profileSummarySchema,
	branch: branchSummarySchema,
	initialRevision: z.object({
		id: z.string(),
		branch: z.string(),
		parents: z.array(z.string()).default([]),
		message: z.string(),
		createdAt: z.string().nullable().optional(),
		actor: z.preprocess(normalizeEmptyPhpArrayToRecord, actorSchema.partial()),
		changeSummary: revisionChangeSummarySchema,
		treeHash: z.string().nullable().optional(),
		tree: z.preprocess(
			normalizeEmptyPhpArrayToRecord,
			z.record(z.string(), z.unknown()).default({}),
		),
	}),
	workspace: workspaceDashboardResponseSchema,
});

export const createBranchResponseSchema = z.object({
	branch: branchSummarySchema.extend({
		createdFromRevisionId: z.string().nullable().optional(),
		headRevisionId: z.string().nullable().optional(),
	}),
	workspace: workspaceDashboardResponseSchema,
});

export const activateProfileResponseSchema = z.object({
	projection: workspaceRefSchema,
	workspace: workspaceDashboardResponseSchema,
});

export const lockMainBranchResponseSchema = z.object({
	branch: branchSummarySchema,
	workspace: workspaceDashboardResponseSchema,
});

export const previewMergeResponseSchema = z.object({
	preview: mergePreviewSchema,
});

export const applyMergeResponseSchema = z.object({
	workspace: workspaceDashboardResponseSchema,
	preview: mergePreviewSchema,
	revision: z.object({
		id: z.string(),
		branch: z.string(),
		parents: z.array(z.string()).default([]),
		message: z.string(),
		createdAt: z.string().nullable().optional(),
		actor: actorSchema.partial(),
		changeSummary: revisionChangeSummarySchema,
		treeHash: z.string().nullable().optional(),
	}),
});

export type WorkspaceRefResponse = z.infer<typeof workspaceRefSchema>;
export type WorkspaceBranchPolicyResponse = z.infer<typeof branchPolicySchema>;
export type WorkspaceProfileSummaryResponse = z.infer<
	typeof profileSummarySchema
>;
export type WorkspaceBranchSummaryResponse = z.infer<
	typeof branchSummarySchema
>;
export type WorkspaceRevisionSummaryResponse = z.infer<
	typeof revisionSummarySchema
>;
export type WorkspaceDashboardResponse = z.infer<
	typeof workspaceDashboardResponseSchema
>;
