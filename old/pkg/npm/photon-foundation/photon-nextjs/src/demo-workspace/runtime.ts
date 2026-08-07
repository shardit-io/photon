"use client";

import type {
	PhotonDocument,
	PhotonInteractionSurfaceDefinition,
	PhotonPageSettings,
	PhotonResolvedPage,
	PhotonResources,
	PhotonSite,
} from "@init/photon";
import {
	applyPhotonSiteDesignPreset,
	mergePhotonProfileSeedIntoSiteSettings,
} from "@init/photon/shared";
import type { PhotonPageService } from "../api/photon.service";
import type {
	PhotonWorkspaceDashboard,
	PhotonWorkspaceSelection,
	PhotonWorkspaceService,
} from "../api/photon-workspace.service";
import { createPhotonFallbackResolvedPage } from "../helpers/default-profile-tree";
import {
	commitWorkspaceSnapshot,
	createDemoWorkspaceRepository,
	createProfileFromSource,
	createWorkspaceBranch,
	createWorkspaceDashboard,
	mergeWorkspaceBranches,
	previewWorkspaceMerge,
	readWorkspaceRepositoryFromStorage,
	resolveWorkspaceSnapshot,
	setWorkspaceMainBranchLocked,
	writeWorkspaceRepositoryToStorage,
} from "./repository";

type WorkspaceRepository = {
	activeProfileId: string;
	profiles: Record<string, any>;
};

/**
 * Surfaces that the demo runtime should seed into every newly
 * created profile. Application bootstrapping calls
 * `setPhotonDemoSeedSurfaces` once with the resolved surface
 * definitions; createProfile then materializes their defaults into
 * the profile's `site.settings` so runtime never reads from in-code
 * fallbacks. Stored as a ref-style holder so the workspace runtime
 * (which is module-level state) can read it without prop drilling.
 */
const photonDemoSeedSurfacesRef: {
	current: PhotonInteractionSurfaceDefinition[] | null;
} = { current: null };

export const setPhotonDemoSeedSurfaces = (
	surfaces: PhotonInteractionSurfaceDefinition[] | null,
) => {
	photonDemoSeedSurfacesRef.current = surfaces;
};

const resolveLocale = (locale?: string) => locale ?? "";

const cloneValue = <Value>(value: Value): Value =>
	JSON.parse(JSON.stringify(value)) as Value;

const withPresetDesign = (
	page: PhotonResolvedPage,
	presetId: null | string,
): PhotonResolvedPage => {
	if (!presetId) {
		return page;
	}

	return {
		...page,
		site: {
			...page.site,
			settings: {
				...page.site.settings,
				design: applyPhotonSiteDesignPreset({}, presetId),
			},
		},
	};
};

const createFallbackSnapshot = (locale?: string, presetId = "aurora-current") =>
	withPresetDesign(
		createPhotonFallbackResolvedPage([], resolveLocale(locale)),
		presetId,
	);

const createSnapshotFromTree = (
	tree: Record<string, unknown> | undefined,
	locale?: string,
): PhotonResolvedPage => {
	const fallback = createFallbackSnapshot(locale);
	const pages = (tree?.pages ?? {}) as Record<
		string,
		{
			document?: PhotonDocument;
			settings?: PhotonPageSettings;
			resources?: PhotonResources;
		}
	>;
	const home = pages.home ?? Object.values(pages)[0] ?? null;
	const siteTree = (tree?.site ?? {}) as {
		settings?: PhotonSite["settings"];
		regions?: Record<string, { document?: PhotonDocument }>;
	};
	const regions = Object.fromEntries(
		Object.entries(siteTree.regions ?? {}).map(([key, region], index) => [
			key,
			{
				key,
				label: key === "header" ? "Header" : key === "footer" ? "Footer" : key,
				order: key === "header" ? 0 : key === "footer" ? 100 : index,
				lockedOnCanvas: true,
				document: region.document ?? fallback.site.regions[key]?.document,
			},
		]),
	);
	const document = home?.document ?? fallback.document;
	const pageSettings = home?.settings ?? fallback.pageSettings;
	const pageSettingsPage =
		(pageSettings.page as Record<string, unknown> | undefined) ?? {};
	const pageName =
		typeof pageSettingsPage.name === "string"
			? pageSettingsPage.name
			: document.name;
	const pagePath =
		typeof pageSettingsPage.path === "string"
			? pageSettingsPage.path
			: document.route;

	return {
		...fallback,
		page: {
			...fallback.page,
			name: pageName,
			route: pagePath,
			routePattern: pagePath,
			navigationRoute: pagePath,
		},
		document,
		resources: home?.resources ?? {},
		pageSettings,
		site: {
			settings: siteTree.settings ?? fallback.site.settings,
			regions:
				Object.keys(regions).length > 0 ? regions : fallback.site.regions,
		},
	};
};

const ensureRepository = (locale?: string): WorkspaceRepository => {
	const existingRepository = readWorkspaceRepositoryFromStorage();

	if (existingRepository) {
		return existingRepository as WorkspaceRepository;
	}

	const repository = createDemoWorkspaceRepository(
		createFallbackSnapshot(locale, "aurora-current"),
	) as WorkspaceRepository;
	writeWorkspaceRepositoryToStorage(repository);

	return repository;
};

const persistRepository = (repository: WorkspaceRepository) => {
	writeWorkspaceRepositoryToStorage(repository);
	return repository;
};

const resolveDashboard = (
	repository: WorkspaceRepository,
	selection?: null | Partial<PhotonWorkspaceSelection>,
): PhotonWorkspaceDashboard =>
	createWorkspaceDashboard(
		repository,
		selection ?? null,
	) as PhotonWorkspaceDashboard;

const resolveSnapshotPage = (
	repository: WorkspaceRepository,
	selection?: null | Partial<PhotonWorkspaceSelection>,
	locale?: string,
) => {
	const snapshot = resolveWorkspaceSnapshot(
		repository,
		selection ?? null,
	) as PhotonResolvedPage | null;
	return snapshot ?? createFallbackSnapshot(locale);
};

const createBranchSummary = (dashboard: PhotonWorkspaceDashboard) =>
	dashboard.branch ?? dashboard.branches[0];

const createRevisionSummary = (dashboard: PhotonWorkspaceDashboard) =>
	dashboard.revision ?? dashboard.history[0];

const photonDemoWorkspaceServiceImpl = {
	async resolveDashboard(
		selection?: Parameters<
			PhotonWorkspaceService["resolveDashboard"]
		>[0],
	) {
		return resolveDashboard(ensureRepository(), selection);
	},
	async createProfile(
		input: Parameters<PhotonWorkspaceService["createProfile"]>[0],
	) {
		const repository = ensureRepository();
		let snapshot: PhotonResolvedPage;

		if (input.source.type === "clone-profile" && input.source.sourceId) {
			snapshot =
				(resolveWorkspaceSnapshot(repository, {
					profileId: input.source.sourceId,
					branch: "main",
					revisionId: input.source.sourceRevisionId ?? null,
				}) as PhotonResolvedPage | null) ??
				createFallbackSnapshot(undefined);
		} else {
			const presetId =
				input.source.type === "preset" ? input.source.sourceId : undefined;
			snapshot = input.tree
				? createSnapshotFromTree(input.tree, undefined)
				: createFallbackSnapshot(undefined, presetId ?? "aurora-current");
		}

		// Apply the profile seed so the brand-new profile already has
		// every interaction surface's defaults materialized in
		// site.settings. After this point the demo runtime never falls
		// back to in-code surface definition defaults.
		const seedSurfaces =
			(
				input as {
					seedSurfaces?: PhotonInteractionSurfaceDefinition[];
				}
			).seedSurfaces ?? photonDemoSeedSurfacesRef.current;
		if (seedSurfaces && seedSurfaces.length > 0) {
			snapshot = {
				...snapshot,
				site: {
					...snapshot.site,
					settings: mergePhotonProfileSeedIntoSiteSettings(
						snapshot.site.settings,
						{ interactionSurfaces: seedSurfaces },
					),
				},
			};
		}

		const result = createProfileFromSource(repository, {
			name: input.name,
			source: input.source,
			snapshot,
			activate: input.activate ?? true,
		});
		const nextRepository = persistRepository(result.repository);
		const dashboard = resolveDashboard(nextRepository, {
			profileId: result.profile.id,
			branch: "main",
			revisionId: null,
		});

		return {
			profile: dashboard.profile!,
			branch: createBranchSummary(dashboard)!,
			initialRevision: createRevisionSummary(dashboard)!,
			workspace: dashboard,
		};
	},
	async activateProfile(
		profileId: Parameters<PhotonWorkspaceService["activateProfile"]>[0],
	) {
		const repository = ensureRepository();
		const profile = repository.profiles[profileId];

		if (!profile) {
			throw new Error("Profile not found");
		}

		const nextRepository = {
			...repository,
			activeProfileId: profileId,
		};
		persistRepository(nextRepository);
		const dashboard = resolveDashboard(nextRepository, {
			profileId,
			branch: profile.activeBranch ?? "main",
			revisionId: null,
		});

		return {
			projection: dashboard.workspace!.ref,
			workspace: dashboard,
		};
	},
	async setMainBranchLocked(
		profileId: Parameters<
			PhotonWorkspaceService["setMainBranchLocked"]
		>[0],
		locked: Parameters<
			PhotonWorkspaceService["setMainBranchLocked"]
		>[1],
	) {
		const repository = ensureRepository();
		const nextRepository = persistRepository(
			setWorkspaceMainBranchLocked(repository, profileId, locked),
		);
		const dashboard = resolveDashboard(nextRepository, {
			profileId,
			branch: "main",
			revisionId: null,
		});

		return {
			branch: createBranchSummary(dashboard)!,
			workspace: dashboard,
		};
	},
	async createBranch(
		profileId: Parameters<PhotonWorkspaceService["createBranch"]>[0],
		input: Parameters<PhotonWorkspaceService["createBranch"]>[1],
	) {
		const repository = ensureRepository();
		const branchResult = createWorkspaceBranch(repository, profileId, {
			name: input.name,
			fromRevisionId: input.fromRevisionId,
		});

		if (!branchResult) {
			throw new Error("Unable to create branch");
		}

		const nextRepository = persistRepository(branchResult.repository);
		const dashboard = resolveDashboard(nextRepository, {
			profileId,
			branch: branchResult.branch.name,
			revisionId: null,
		});

		return {
			branch: createBranchSummary(dashboard)!,
			workspace: dashboard,
		};
	},
	async previewMerge(
		profileId: Parameters<PhotonWorkspaceService["previewMerge"]>[0],
		input: Parameters<PhotonWorkspaceService["previewMerge"]>[1],
	) {
		return previewWorkspaceMerge(ensureRepository(), profileId, input);
	},
	async applyMerge(
		profileId: Parameters<PhotonWorkspaceService["applyMerge"]>[0],
		input: Parameters<PhotonWorkspaceService["applyMerge"]>[1],
	) {
		const mergeResult = mergeWorkspaceBranches(ensureRepository(), profileId, {
			sourceBranch: input.sourceBranch,
			targetBranch: input.targetBranch,
			strategy: input.strategy,
			manualResolutions: input.manualResolutions,
			expectedSourceHeadRevisionId: input.expectedSourceHeadRevisionId,
			expectedTargetHeadRevisionId: input.expectedTargetHeadRevisionId,
			message: input.message,
		});
		const nextRepository = persistRepository(mergeResult.repository);
		const dashboard = resolveDashboard(nextRepository, {
			profileId,
			branch: input.targetBranch,
			revisionId: null,
		});

		return {
			workspace: dashboard,
			preview: previewWorkspaceMerge(nextRepository, profileId, input),
			revision: createRevisionSummary(dashboard)!,
		};
	},
};

export const photonDemoWorkspaceService =
	photonDemoWorkspaceServiceImpl as unknown as PhotonWorkspaceService;

const photonDemoPageServiceImpl = {
	async listPages(
		options?: Parameters<PhotonPageService["listPages"]>[0],
	) {
		const page = resolveSnapshotPage(
			ensureRepository(options?.locale),
			options?.workspace,
			options?.locale,
		);

		return {
			pages: page.pages,
			workspace: page.workspace ?? null,
			capabilities: page.capabilities ?? null,
			integrations: [],
		};
	},
	async resolvePage(
		_path: Parameters<PhotonPageService["resolvePage"]>[0],
		options?: Parameters<PhotonPageService["resolvePage"]>[1],
	) {
		const repository = ensureRepository(options?.locale);
		const page = resolveSnapshotPage(
			repository,
			options?.workspace,
			options?.locale,
		);
		const dashboard = resolveDashboard(repository, options?.workspace);

		return {
			...cloneValue(page),
			workspace: dashboard.workspace,
			capabilities: dashboard.capabilities,
			revision: dashboard.revision,
		};
	},
	async show(
		_documentKey: Parameters<PhotonPageService["show"]>[0],
		options?: Parameters<PhotonPageService["show"]>[1],
	) {
		const page = resolveSnapshotPage(
			ensureRepository(options?.locale),
			options?.workspace,
			options?.locale,
		);

		return {
			document: page.document,
			resources: page.resources,
		};
	},
	async search() {
		return {
			results: [],
			workspace: null,
			capabilities: null,
		};
	},
	async save(
		_documentKey: Parameters<PhotonPageService["save"]>[0],
		document: Parameters<PhotonPageService["save"]>[1],
	) {
		return { document };
	},
	async savePage(input: Parameters<PhotonPageService["savePage"]>[0]) {
		// Demo runtime persists saves to the in-memory repository so the
		// next resolvePage returns the user's edits — without this the
		// host's post-save resolvePage hydrate would overwrite the store
		// with the stale seed snapshot and revert visible field values.
		const repository = ensureRepository();
		const branchSelection = {
			profileId: input.workspace.profileId,
			branch: input.workspace.branch,
			revisionId: null,
		};
		const currentSnapshot =
			(resolveWorkspaceSnapshot(repository, branchSelection) as
				| (PhotonResolvedPage & Record<string, unknown>)
				| null) ?? createFallbackSnapshot();
		const nextPage = {
			...currentSnapshot.page,
			route: input.path,
			routePattern: input.path,
			navigationRoute: input.path,
		};
		const nextSnapshot = {
			...currentSnapshot,
			page: nextPage,
			document: cloneValue(input.document),
			resources: cloneValue(input.resources),
			pageSettings: cloneValue(input.pageSettings),
			site: cloneValue(input.site),
		};
		const commitResult = commitWorkspaceSnapshot(
			repository,
			branchSelection,
			{
				snapshot: nextSnapshot,
				message: input.commitMessage ?? "Save",
			},
		);

		if (!commitResult) {
			return {
				document: input.document,
				resources: input.resources,
				pageSettings: input.pageSettings,
				site: input.site,
				workspace: {
					ref: {
						profileId: input.workspace.profileId,
						branch: input.workspace.branch,
						revisionId: input.workspace.revisionId ?? undefined,
						readonly: Boolean(input.workspace.revisionId),
					},
					headRevisionId: input.expectedHeadRevisionId,
				},
				capabilities: null,
				revision: null,
			};
		}

		const nextRepository = persistRepository(commitResult.repository);
		const dashboard = resolveDashboard(nextRepository, branchSelection);

		return {
			document: input.document,
			resources: input.resources,
			pageSettings: input.pageSettings,
			site: input.site,
			workspace: dashboard.workspace,
			capabilities: dashboard.capabilities,
			revision: commitResult.revision,
		};
	},
	async createPage(
		input: Parameters<PhotonPageService["createPage"]>[0],
	) {
		return {
			page: {
				key: input.name.toLowerCase().replace(/[^a-z0-9]+/g, "-"),
				name: input.name,
				description: null,
				group: "Pages",
				kind: "page" as const,
				route: input.route,
				routePattern: input.route,
				navigationRoute: input.route,
				canOpen: true,
				canDuplicate: true,
				isDynamic: false,
			},
			document: input.document ?? createFallbackSnapshot().document,
			resources: {},
			pageSettings:
				input.pageSettings ??
				({
					page: {
						name: input.name,
						path: input.route,
					},
				} satisfies PhotonPageSettings),
			site: input.site ?? createFallbackSnapshot().site,
			workspace: null,
			capabilities: null,
			revision: null,
		};
	},
	async uploadTemporaryMedia(
		input: Parameters<PhotonPageService["uploadTemporaryMedia"]>[0],
	) {
		return {
			kind: "media" as const,
			url: URL.createObjectURL(input.file),
			previewUrl: null,
			temporaryUploadId: `demo-upload-${Date.now().toString(36)}`,
			name: input.file.name,
			fileName: input.file.name,
			mimeType: input.file.type,
			size: input.file.size,
			extension: null,
			width: null,
			height: null,
			context: "photon-demo",
			expiresAt: null,
			uploadedAt: new Date().toISOString(),
		};
	},
};

export const photonDemoPageService =
	photonDemoPageServiceImpl as unknown as PhotonPageService;

export const photonDemoSdkRuntime = {
	pageService: photonDemoPageService,
	workspaceService: photonDemoWorkspaceService,
	setRequestLocale: () => undefined,
};
