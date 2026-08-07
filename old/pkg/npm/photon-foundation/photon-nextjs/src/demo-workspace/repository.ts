const workspaceStorageKey = "photon:workspace-repository:v1";

type WorkspaceSnapshot = Record<string, any>;

type WorkspaceActor = {
	id: string;
	type: string;
	label: string;
};

type WorkspaceChangeSummaryEntry = {
	path: string;
	action?: string;
	label?: string;
	[key: string]: unknown;
};

type WorkspaceRevision = {
	id: string;
	branch: string;
	parents: string[];
	message: string;
	createdAt: string;
	actor: WorkspaceActor;
	treeHash: string;
	changeSummary: WorkspaceChangeSummaryEntry[];
	touchedPaths: string[];
	snapshot: WorkspaceSnapshot;
};

type WorkspaceBranch = {
	name: string;
	headRevisionId: string | null;
	createdFromRevisionId: string | null;
	isLocked: boolean;
	directWritePolicy: string;
	createdBy?: WorkspaceActor;
	createdAt?: string;
};

type WorkspaceProfile = {
	id: string;
	key: string;
	name: string;
	source: Record<string, any>;
	mainBranch: string;
	activeBranch: string;
	mainLocked: boolean;
	branches: Record<string, WorkspaceBranch>;
	revisions: Record<string, WorkspaceRevision>;
	createdAt: string;
	updatedAt: string;
};

export type WorkspaceRepository = {
	activeProfileId: string;
	profiles: Record<string, WorkspaceProfile>;
};

type WorkspaceSelection = {
	profileId?: string | null;
	branch?: string | null;
	revisionId?: string | null;
};

const cloneValue = <Value>(value: Value): Value =>
	JSON.parse(JSON.stringify(value)) as Value;

const toKebab = (value: unknown) => {
	const normalized = String(value ?? "")
		.trim()
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, "-")
		.replace(/^-+|-+$/g, "");

	return normalized || "profile";
};

const actor = (label = "Demo admin") => ({
	id: "demo-admin",
	type: "user",
	label,
});

const ensureDesignPreset = (
	snapshot: WorkspaceSnapshot,
	presetId = "aurora-current",
) => {
	const nextSnapshot = cloneValue(snapshot);
	nextSnapshot.site = nextSnapshot.site ?? {};
	nextSnapshot.site.settings = nextSnapshot.site.settings ?? {};
	nextSnapshot.site.settings.design = {
		...(nextSnapshot.site.settings.design ?? {}),
		presetId,
	};
	return nextSnapshot;
};

export const resolveSnapshotPresetId = (snapshot?: null | WorkspaceSnapshot) =>
	snapshot?.site?.settings?.design?.presetId ?? null;

export const applySnapshotPreset = (
	snapshot: WorkspaceSnapshot,
	presetId: string,
) => ensureDesignPreset(snapshot, presetId);

const createRevision = ({
	id,
	branch,
	parents = [],
	message,
	snapshot,
	createdAt,
	actorLabel = "Demo admin",
	changeSummary = [],
}: {
	id: string;
	branch: string;
	parents?: string[];
	message: string;
	snapshot: WorkspaceSnapshot;
	createdAt?: string;
	actorLabel?: string;
	changeSummary?: WorkspaceChangeSummaryEntry[];
}): WorkspaceRevision => ({
	id,
	branch,
	parents,
	message,
	createdAt: createdAt ?? new Date().toISOString(),
	actor: actor(actorLabel),
	treeHash: `tree-${id}`,
	changeSummary,
	touchedPaths: changeSummary.map((entry) => entry.path),
	snapshot: cloneValue(snapshot),
});

const createBranch = ({
	name = "main",
	headRevisionId,
	createdFromRevisionId = null,
	isLocked = false,
}: {
	name?: string;
	headRevisionId: string | null;
	createdFromRevisionId?: string | null;
	isLocked?: boolean;
}): WorkspaceBranch => ({
	name,
	headRevisionId,
	createdFromRevisionId,
	isLocked,
	directWritePolicy: "allowed",
});

const createProfile = ({
	id,
	key,
	name,
	source = { type: "preset", sourceId: "aurora-current" },
	seedRevisionId,
	snapshot,
	activeBranch = "main",
	createdAt = "2026-04-11T00:00:00.000Z",
	actorLabel = "Demo admin",
}: {
	id: string;
	key: string;
	name: string;
	source?: Record<string, any>;
	seedRevisionId: string;
	snapshot: WorkspaceSnapshot;
	activeBranch?: string;
	createdAt?: string;
	actorLabel?: string;
}): WorkspaceProfile => {
	const revision = createRevision({
		id: seedRevisionId,
		branch: "main",
		message: "Seed profile",
		snapshot,
		createdAt,
		actorLabel,
		changeSummary: [
			{
				path: "site.settings.design.presetId",
				action: "added",
				label: "Design preset",
			},
		],
	});

	return {
		id,
		key,
		name,
		source,
		mainBranch: "main",
		activeBranch,
		mainLocked: false,
		branches: {
			main: createBranch({
				name: "main",
				headRevisionId: revision.id,
				createdFromRevisionId: null,
			}),
		},
		revisions: {
			[revision.id]: revision,
		},
		createdAt,
		updatedAt: createdAt,
	};
};

export const createInitialWorkspaceRepository = (
	initialPage: WorkspaceSnapshot,
	actorLabel = "Demo admin",
): WorkspaceRepository => {
	const snapshot = ensureDesignPreset(initialPage, "aurora-current");
	const profile = createProfile({
		id: "profile-primary-website",
		key: "primary-website",
		name: "Primary Website",
		seedRevisionId: "rev-primary-main-seed",
		snapshot,
		actorLabel,
	});

	return {
		activeProfileId: profile.id,
		profiles: {
			[profile.id]: profile,
		},
	};
};

export const createDemoWorkspaceRepository = (
	initialPage: WorkspaceSnapshot,
): WorkspaceRepository => {
	const primarySnapshot = ensureDesignPreset(initialPage, "aurora-current");
	const campaignSnapshot = ensureDesignPreset(initialPage, "aurora-current");
	const primaryProfile = createProfile({
		id: "profile-primary-website",
		key: "primary-website",
		name: "Primary Website",
		seedRevisionId: "rev-primary-main-seed",
		snapshot: primarySnapshot,
	});
	const campaignProfile = createProfile({
		id: "profile-campaign-branch-profile",
		key: "campaign-branch-profile",
		name: "Campaign Branch Profile",
		seedRevisionId: "rev-campaign-branch-profile-main-seed",
		snapshot: campaignSnapshot,
		source: { type: "preset", sourceId: "aurora-current" },
		createdAt: "2026-04-11T00:00:01.000Z",
	});

	return {
		activeProfileId: primaryProfile.id,
		profiles: {
			[primaryProfile.id]: primaryProfile,
			[campaignProfile.id]: campaignProfile,
		},
	};
};

const createRevisionId = (
	profile: WorkspaceProfile,
	branchName: string,
	suffix = "commit",
) =>
	`rev-${profile.key}-${branchName}-${suffix}-${Date.now().toString(36)}-${Math.random()
		.toString(36)
		.slice(2, 8)}`;

export const createWorkspaceBranch = (
	repository: WorkspaceRepository,
	profileId: string,
	{
		name,
		fromRevisionId,
		actorLabel = "Demo admin",
	}: {
		name?: string;
		fromRevisionId?: string | null;
		actorLabel?: string;
	},
) => {
	const nextRepository = cloneValue(repository);
	const profile = nextRepository.profiles[profileId];
	const branchName = String(name ?? "").trim();

	if (!profile || !branchName || profile.branches[branchName]) {
		return null;
	}

	const sourceRevisionId =
		fromRevisionId ??
		profile.branches[profile.activeBranch ?? profile.mainBranch ?? "main"]
			?.headRevisionId ??
		null;

	if (!sourceRevisionId || !profile.revisions[sourceRevisionId]) {
		return null;
	}

	const branch = createBranch({
		name: branchName,
		headRevisionId: sourceRevisionId,
		createdFromRevisionId: sourceRevisionId,
	});
	branch.createdBy = actor(actorLabel);
	branch.createdAt = new Date().toISOString();
	profile.branches[branchName] = branch;
	profile.activeBranch = branchName;
	profile.updatedAt = branch.createdAt;

	return {
		repository: nextRepository,
		branch,
	};
};

export const setWorkspaceMainBranchLocked = (
	repository: WorkspaceRepository,
	profileId: string,
	locked: boolean,
) => {
	const nextRepository = cloneValue(repository);
	const profile = nextRepository.profiles[profileId];

	if (!profile) {
		return nextRepository;
	}

	profile.mainLocked = Boolean(locked);
	if (profile.branches.main) {
		profile.branches.main.isLocked = Boolean(locked);
		profile.branches.main.directWritePolicy = locked ? "forbidden" : "allowed";
	}
	profile.updatedAt = new Date().toISOString();

	return nextRepository;
};

export const commitWorkspaceSnapshot = (
	repository: WorkspaceRepository,
	selection: WorkspaceSelection & { profileId: string },
	{
		snapshot,
		actorLabel = "Demo admin",
		message = "Commit workspace",
	}: {
		snapshot: WorkspaceSnapshot;
		actorLabel?: string;
		message?: string;
	},
) => {
	const nextRepository = cloneValue(repository);
	const profile = nextRepository.profiles[selection.profileId];
	const branchName = selection.branch ?? "main";
	const branch = profile?.branches[branchName];

	if (!profile || !branch || selection.revisionId || branch.isLocked) {
		return null;
	}

	const parentRevisionId = branch.headRevisionId;
	const revision = createRevision({
		id: createRevisionId(profile, branchName),
		branch: branchName,
		parents: parentRevisionId ? [parentRevisionId] : [],
		message,
		snapshot,
		actorLabel,
		changeSummary: [
			{
				path: "site.settings.design.presetId",
				action: "updated",
				label: "Design preset",
			},
		],
	});

	profile.revisions[revision.id] = revision;
	branch.headRevisionId = revision.id;
	profile.activeBranch = branchName;
	profile.updatedAt = revision.createdAt;

	return {
		repository: nextRepository,
		revision,
	};
};

export const readWorkspaceRepositoryFromStorage =
	(): WorkspaceRepository | null => {
		if (typeof window === "undefined") {
			return null;
		}

		const rawRepository = window.localStorage.getItem(workspaceStorageKey);
		if (!rawRepository) {
			return null;
		}

		try {
			return JSON.parse(rawRepository) as WorkspaceRepository;
		} catch {
			return null;
		}
	};

export const writeWorkspaceRepositoryToStorage = (
	repository: WorkspaceRepository,
) => {
	if (typeof window === "undefined") {
		return;
	}

	window.localStorage.setItem(workspaceStorageKey, JSON.stringify(repository));
};

export const resolveWorkspaceSelection = (
	repository: WorkspaceRepository,
	selection?: null | WorkspaceSelection,
) => {
	const fallbackProfile =
		(selection?.profileId ? repository.profiles[selection.profileId] : null) ??
		repository.profiles[repository.activeProfileId] ??
		Object.values(repository.profiles)[0] ??
		null;

	if (!fallbackProfile) {
		return null;
	}

	const branchName =
		selection?.branch && fallbackProfile.branches[selection.branch]
			? selection.branch
			: fallbackProfile.activeBranch &&
					fallbackProfile.branches[fallbackProfile.activeBranch]
				? fallbackProfile.activeBranch
				: (fallbackProfile.mainBranch ?? "main");
	const branch = fallbackProfile.branches[branchName];

	if (!branch) {
		return null;
	}

	const revisionId =
		selection?.revisionId && fallbackProfile.revisions[selection.revisionId]
			? selection.revisionId
			: branch.headRevisionId;

	return {
		profile: fallbackProfile,
		branch,
		branchName,
		revisionId,
		revision: revisionId ? fallbackProfile.revisions[revisionId] : null,
		selection: {
			profileId: fallbackProfile.id,
			branch: branchName,
			revisionId: selection?.revisionId ?? null,
		},
	};
};

const toBranchSummary = (
	profile: WorkspaceProfile,
	branchName: string,
	branch: WorkspaceBranch,
) => ({
	id: `${profile.id}:${branchName}`,
	profileId: profile.id,
	name: branch.name,
	headRevisionId: branch.headRevisionId ?? null,
	createdFromRevisionId: branch.createdFromRevisionId ?? null,
	createdBy: branch.createdBy ?? actor(),
	createdAt: branch.createdAt ?? profile.createdAt ?? null,
	isMain: branchName === (profile.mainBranch ?? "main"),
	isLocked: Boolean(branch.isLocked),
	directWritePolicy: branch.directWritePolicy ?? "allowed",
});

const toRevisionSummary = (revision: WorkspaceRevision) => ({
	id: revision.id,
	branch: revision.branch,
	parents: revision.parents ?? [],
	message: revision.message,
	createdAt: revision.createdAt ?? null,
	actor: revision.actor ?? actor(),
	treeHash: revision.treeHash ?? null,
	changeSummary: revision.changeSummary ?? [],
});

const toProfileSummary = (
	repository: WorkspaceRepository,
	profile: WorkspaceProfile,
) => ({
	id: profile.id,
	key: profile.key,
	name: profile.name,
	status: profile.id === repository.activeProfileId ? "active" : "inactive",
	activeBranch: profile.activeBranch ?? profile.mainBranch ?? "main",
	activeRevisionId:
		profile.branches[profile.activeBranch ?? profile.mainBranch ?? "main"]
			?.headRevisionId ?? null,
	source: profile.source ?? { type: "preset", sourceId: "aurora-current" },
	sourceLabel: profile.source?.sourceId ?? null,
	branchPolicies: {
		mainLocked: Boolean(profile.mainLocked),
		mainDirectWritePolicy: profile.mainLocked ? "forbidden" : "allowed",
	},
	createdAt: profile.createdAt ?? null,
	updatedAt: profile.updatedAt ?? null,
});

const toWorkspaceDescriptor = (
	profile: WorkspaceProfile,
	branch: WorkspaceBranch,
	revisionId: string | null,
) => ({
	ref: {
		profileId: profile.id,
		branch: branch.name,
		revisionId: revisionId === branch.headRevisionId ? null : revisionId,
		readonly: revisionId !== branch.headRevisionId,
	},
	headRevisionId: branch.headRevisionId ?? null,
	profileName: profile.name,
	branchLabel: branch.name,
	revisionLabel: revisionId,
	readonlyReason: revisionId !== branch.headRevisionId ? "revision" : null,
});

export const createWorkspaceDashboard = (
	repository: WorkspaceRepository,
	selection?: null | WorkspaceSelection,
) => {
	const resolved = resolveWorkspaceSelection(repository, selection);

	if (!resolved) {
		return {
			activeWorkspace: null,
			profiles: [],
			workspace: null,
			capabilities: null,
			profile: null,
			branch: null,
			revision: null,
			history: [],
			branches: [],
			branchPolicy: null,
			currentPresetId: null,
		};
	}

	const { profile, branch, branchName, revisionId, revision } = resolved;
	const activeProfile =
		repository.profiles[repository.activeProfileId] ?? profile;
	const activeBranch =
		activeProfile.branches[
			activeProfile.activeBranch ?? activeProfile.mainBranch ?? "main"
		] ?? activeProfile.branches.main;
	const isReadonlyRevision = Boolean(
		revisionId && revisionId !== branch.headRevisionId,
	);
	const isMainBranch = branchName === (profile.mainBranch ?? "main");
	const isLocked =
		Boolean(isMainBranch && profile.mainLocked) || Boolean(branch.isLocked);
	const canCommit = !isReadonlyRevision && !isLocked;
	const branches = Object.entries(profile.branches).map(([name, item]) =>
		toBranchSummary(profile, name, item as WorkspaceBranch),
	);
	const history = Object.values(profile.revisions)
		.filter(
			(candidate): candidate is WorkspaceRevision =>
				(candidate as WorkspaceRevision).branch === branchName,
		)
		.map(toRevisionSummary)
		.sort((left, right) =>
			String(right.createdAt ?? "").localeCompare(String(left.createdAt ?? "")),
		);

	return {
		activeWorkspace: activeBranch
			? toWorkspaceDescriptor(
					activeProfile,
					activeBranch,
					activeBranch.headRevisionId,
				)
			: null,
		profiles: Object.values(repository.profiles).map((candidate) =>
			toProfileSummary(repository, candidate),
		),
		workspace: toWorkspaceDescriptor(profile, branch, revisionId),
		capabilities: {
			canEdit: canCommit,
			canCommit,
			canBranch: true,
			canMerge: !isReadonlyRevision,
			canEditMain: !profile.mainLocked,
			isReadonlyRevision,
			isMainLocked: Boolean(profile.mainLocked),
		},
		profile: toProfileSummary(repository, profile),
		branch: toBranchSummary(profile, branchName, branch),
		revision: revision ? toRevisionSummary(revision) : null,
		history,
		branches,
		branchPolicy: {
			isMainBranch,
			isLocked,
			directWritePolicy: isLocked ? "forbidden" : "allowed",
			lockReason: isLocked ? "Demo lock" : null,
			lockedAt: null,
			lockedBy: null,
		},
		currentPresetId: revision
			? resolveSnapshotPresetId(revision.snapshot)
			: null,
	};
};

export const resolveWorkspaceSnapshot = (
	repository: WorkspaceRepository,
	selection?: null | WorkspaceSelection,
) =>
	resolveWorkspaceSelection(repository, selection)?.revision?.snapshot ?? null;

export const createProfileFromSource = (
	repository: WorkspaceRepository,
	{
		name,
		source,
		snapshot,
		activate = true,
	}: {
		name: string;
		source: Record<string, any>;
		snapshot: WorkspaceSnapshot;
		activate?: boolean;
	},
) => {
	const nextRepository = cloneValue(repository);
	const baseKey = toKebab(name);
	let key = baseKey;
	let index = 2;

	while (
		Object.values(nextRepository.profiles).some(
			(profile) => profile.key === key,
		)
	) {
		key = `${baseKey}-${index}`;
		index += 1;
	}

	const id = `profile-${key}`;
	const revisionId = `rev-${key}-main-seed`;
	const profile = createProfile({
		id,
		key,
		name,
		source,
		seedRevisionId: revisionId,
		snapshot,
		createdAt: new Date().toISOString(),
	});

	nextRepository.profiles[id] = profile;

	if (activate) {
		nextRepository.activeProfileId = id;
	}

	return {
		repository: nextRepository,
		profile,
		branch: profile.branches.main,
		revision: profile.revisions[revisionId],
	};
};

export const mergeWorkspaceBranches = (
	repository: WorkspaceRepository,
	profileId: string,
	{
		sourceBranch,
		targetBranch,
		strategy,
		manualResolutions = {},
		expectedSourceHeadRevisionId,
		expectedTargetHeadRevisionId,
		message,
		actorLabel = "Demo admin",
	}: {
		sourceBranch: string;
		targetBranch: string;
		strategy: string;
		manualResolutions?: Record<string, { kind?: string; value?: unknown }>;
		expectedSourceHeadRevisionId?: string | null;
		expectedTargetHeadRevisionId?: string | null;
		message?: string;
		actorLabel?: string;
	},
) => {
	const nextRepository = cloneValue(repository);
	const profile = nextRepository.profiles[profileId];
	const source = profile?.branches[sourceBranch];
	const target = profile?.branches[targetBranch];

	if (!profile || !source || !target) {
		throw new Error("Branch not found");
	}

	if (
		(expectedSourceHeadRevisionId &&
			source.headRevisionId !== expectedSourceHeadRevisionId) ||
		(expectedTargetHeadRevisionId &&
			target.headRevisionId !== expectedTargetHeadRevisionId)
	) {
		throw new Error("Branch head changed after preview");
	}

	if (target.isLocked) {
		throw new Error("Target branch is locked");
	}

	if (strategy === "take_newest_change") {
		const sourceRevision = source.headRevisionId
			? profile.revisions[source.headRevisionId]
			: null;
		const targetRevision = target.headRevisionId
			? profile.revisions[target.headRevisionId]
			: null;

		if (
			String(targetRevision?.createdAt ?? "") >=
			String(sourceRevision?.createdAt ?? "")
		) {
			return {
				repository: nextRepository,
				revision: targetRevision,
			};
		}
	}

	const sourceRevision = source.headRevisionId
		? profile.revisions[source.headRevisionId]
		: null;
	const targetRevision = target.headRevisionId
		? profile.revisions[target.headRevisionId]
		: null;

	if (!sourceRevision || !targetRevision) {
		throw new Error("Branch revision not found");
	}

	let nextSnapshot = cloneValue(sourceRevision.snapshot);

	if (strategy === "manual") {
		nextSnapshot = cloneValue(targetRevision.snapshot);
		const presetResolution = manualResolutions["site.settings.design.presetId"];
		const resolvedPreset =
			presetResolution?.kind === "manual"
				? presetResolution.value
				: presetResolution?.kind === "source"
					? resolveSnapshotPresetId(sourceRevision.snapshot)
					: presetResolution?.kind === "delete"
						? null
						: resolveSnapshotPresetId(targetRevision.snapshot);

		if (typeof resolvedPreset === "string" && resolvedPreset) {
			nextSnapshot = applySnapshotPreset(nextSnapshot, resolvedPreset);
		}
	}

	const revision = createRevision({
		id: createRevisionId(profile, targetBranch, "merge"),
		branch: targetBranch,
		parents: [target.headRevisionId, source.headRevisionId].filter(
			(value): value is string => typeof value === "string" && value !== "",
		),
		message: message ?? `Merge ${sourceBranch} into ${targetBranch}`,
		snapshot: nextSnapshot,
		actorLabel,
		changeSummary: [
			{
				path: "site.settings.design.presetId",
				action: "updated",
				label: "Design preset",
			},
		],
	});

	profile.revisions[revision.id] = revision;
	target.headRevisionId = revision.id;
	profile.activeBranch = targetBranch;
	profile.updatedAt = revision.createdAt;

	return {
		repository: nextRepository,
		revision,
	};
};

export const previewWorkspaceMerge = (
	repository: WorkspaceRepository,
	profileId: string,
	{
		sourceBranch,
		targetBranch,
	}: {
		sourceBranch: string;
		targetBranch: string;
	},
) => {
	const profile = repository.profiles[profileId];
	const source = profile?.branches[sourceBranch];
	const target = profile?.branches[targetBranch];
	const sourceRevision = source?.headRevisionId
		? profile.revisions[source.headRevisionId]
		: null;
	const targetRevision = target?.headRevisionId
		? profile.revisions[target.headRevisionId]
		: null;
	const sourcePreset = resolveSnapshotPresetId(sourceRevision?.snapshot);
	const targetPreset = resolveSnapshotPresetId(targetRevision?.snapshot);
	const changed = sourcePreset !== targetPreset;

	return {
		mergeBaseRevisionId: target?.createdFromRevisionId ?? null,
		sourceHeadRevisionId: source?.headRevisionId ?? null,
		targetHeadRevisionId: target?.headRevisionId ?? null,
		conflicts: changed
			? [
					{
						path: "site.settings.design.presetId",
						nodeType: "setting",
						baseValue: null,
						sourceValue: sourcePreset,
						targetValue: targetPreset,
						sourceRevisionId: source?.headRevisionId ?? null,
						targetRevisionId: target?.headRevisionId ?? null,
					},
				]
			: [],
		autoResolved: [],
		cleanChanges: changed
			? []
			: [
					{
						path: "site.settings.design.presetId",
						nodeType: "setting",
						change: "updated",
						sourceRevisionId: source?.headRevisionId ?? null,
						targetRevisionId: target?.headRevisionId ?? null,
					},
				],
	};
};

export { workspaceStorageKey };
