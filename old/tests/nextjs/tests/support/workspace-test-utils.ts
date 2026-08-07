import fs from "node:fs";
import path from "node:path";
import { pathToFileURL } from "node:url";
import type { Page } from "@playwright/test";
import { expect } from "@playwright/test";

const repoRoot = path.resolve(process.cwd(), "..");
const hostWorkspaceDomainModulePath =
	"/hostfs/home/user/ws/apps/photon/nextjs/src/modules/photon/domain/photon-workspace-repository.js";
const workspaceDomainModulePath = fs.existsSync(hostWorkspaceDomainModulePath)
	? hostWorkspaceDomainModulePath
	: path.resolve(
			repoRoot,
			"nextjs/src/modules/photon/domain/photon-workspace-repository.js",
		);

type WorkspaceDomainModule = {
	commitWorkspaceSnapshot: (...args: any[]) => any;
	createInitialWorkspaceRepository: (...args: any[]) => any;
	createWorkspaceBranch: (...args: any[]) => any;
	setWorkspaceMainBranchLocked: (...args: any[]) => any;
};

const loadWorkspaceDomainModule = () =>
	import(
		pathToFileURL(workspaceDomainModulePath).href
	) as Promise<WorkspaceDomainModule>;

export type WorkspaceRevision = {
	id: string;
	createdAt: string;
	message: string;
	parents?: string[];
	snapshot: {
		site?: {
			settings?: {
				design?: {
					presetId?: string;
				};
			};
		};
	};
};

export type WorkspaceProfile = {
	id: string;
	key: string;
	mainBranch: string;
	mainLocked: boolean;
	branches: Record<
		string,
		{
			name: string;
			headRevisionId: string;
			createdFromRevisionId: string;
		}
	>;
	revisions: Record<string, WorkspaceRevision>;
};

export type WorkspaceRepository = {
	activeProfileId: string;
	profiles: Record<string, WorkspaceProfile>;
};

export const workspacePanelSelector = '[data-testid="photon-workspace-panel"]';
export const currentPresetSelector =
	'[data-testid="photon-workspace-current-preset"]';
export const readonlyBadgeSelector =
	'[data-testid="photon-workspace-readonly-badge"]';
export const readonlyOverlaySelector =
	'[data-testid="photon-workspace-readonly-overlay"]';
export const workspaceStorageKey = "photon:workspace-repository:v1";

export const readSiteCssVar = async (
	page: Page,
	property: "--photon-site-background" | "--photon-site-accent",
) =>
	page.evaluate((cssProperty) => {
		return getComputedStyle(document.querySelector("main") ?? document.body)
			.getPropertyValue(cssProperty)
			.trim();
	}, property);

export const waitForSiteCssVar = async (
	page: Page,
	property: "--photon-site-background" | "--photon-site-accent",
	value: string,
) => {
	await expect.poll(() => readSiteCssVar(page, property)).toBe(value);
};

export const gotoBuilder = async (
	page: Page,
	locale: "en" | "ru" = "en",
	mode: "builder" | "content" | "preview" = "builder",
) => {
	const modeParam = mode === "preview" ? "" : `?mode=${mode}`;

	await page.goto(`/${locale}${modeParam}`, { waitUntil: "domcontentloaded" });
	await expect(page.locator(workspacePanelSelector)).toBeVisible();
};

export const commitPreset = async (page: Page, presetId: string) => {
	await page
		.locator('[data-testid="photon-workspace-preset-select"]')
		.selectOption(presetId);
	await page.locator('[data-testid="photon-workspace-preset-commit"]').click();
};

export const readWorkspaceRepository = async (page: Page) =>
	page.evaluate((storageKey) => {
		const rawValue = window.localStorage.getItem(storageKey);

		return rawValue ? (JSON.parse(rawValue) as WorkspaceRepository) : null;
	}, workspaceStorageKey);

export const findProfileByKey = (
	repository: WorkspaceRepository,
	profileKey: string,
) => {
	const profile = Object.values(repository.profiles).find(
		(candidate) => candidate.key === profileKey,
	);

	if (!profile) {
		throw new Error(`Profile ${profileKey} not found`);
	}

	return profile;
};

export const resolveBranchHeadRevision = (
	repository: WorkspaceRepository,
	profileKey: string,
	branchName: string,
) => {
	const profile = findProfileByKey(repository, profileKey);
	const branch = profile.branches[branchName];

	if (!branch) {
		throw new Error(`Branch ${branchName} not found in ${profileKey}`);
	}

	return profile.revisions[branch.headRevisionId];
};

export const expectMergePreviewToRender = async (page: Page) => {
	const conflictsText =
		(await page
			.locator('[data-testid="photon-merge-conflicts"]')
			.textContent()) ?? "";

	expect(
		conflictsText.includes("No conflicts in preview.") ||
			conflictsText.includes("site.settings.design.presetId"),
	).toBe(true);
};

export const presetConflictSelector =
	'[data-testid="photon-merge-conflict-site-settings-design-presetId"]';

export const applyMerge = async (
	page: Page,
	sourceBranch: string,
	targetBranch: string,
	strategy: "take_source_branch" | "take_newest_change" | "manual",
) => {
	const sourceBranchSelect = page.locator(
		'[data-testid="photon-merge-source-branch"]',
	);
	const targetBranchSelect = page.locator(
		'[data-testid="photon-merge-target-branch"]',
	);
	const strategySelect = page.locator('[data-testid="photon-merge-strategy"]');
	await sourceBranchSelect.selectOption(sourceBranch);
	await targetBranchSelect.selectOption(targetBranch);
	await strategySelect.selectOption(strategy);
	await expect(sourceBranchSelect).toHaveValue(sourceBranch);
	await expect(targetBranchSelect).toHaveValue(targetBranch);
	await expect(strategySelect).toHaveValue(strategy);
	await page.locator('[data-testid="photon-merge-preview"]').click();
	await expectMergePreviewToRender(page);
	await page.locator('[data-testid="photon-merge-apply"]').click();
};

export const openBranch = async (page: Page, branchName: string) => {
	await page
		.locator(`[data-testid="photon-branch-card-${branchName}"]`)
		.click();
	await expect(
		page.locator('[data-testid="photon-current-branch"]'),
	).toContainText(branchName);
};

const createResolvedPageFixture = () => {
	const page = {
		key: "home",
		name: "Home",
		description: "Home page",
		group: "Pages",
		kind: "page" as const,
		route: "/",
		routePattern: "/",
		navigationRoute: "/",
		canOpen: true,
		canDuplicate: true,
		isDynamic: false,
	};

	return {
		page,
		document: {
			id: "document-home",
			name: "Home",
			route: "/",
			updatedAt: "2026-04-11T00:00:00.000Z",
			blocks: [],
		},
		resources: {},
		pageSettings: {
			page: {
				name: "Home",
				path: "/",
			},
		},
		runtimeData: {},
		site: {
			settings: {
				design: {
					presetId: "aurora-current",
				},
			},
			regions: {},
		},
		pages: [page],
	};
};

const withPreset = (
	snapshot: ReturnType<typeof createResolvedPageFixture>,
	presetId: string,
) => ({
	...snapshot,
	site: {
		...snapshot.site,
		settings: {
			...snapshot.site.settings,
			design: {
				...((snapshot.site.settings.design as Record<string, unknown>) ?? {}),
				presetId,
			},
		},
	},
});

export const buildMergeRepository = async ({
	sourceBranch,
	sourcePresetId,
	lockMain = false,
}: {
	sourceBranch: string;
	sourcePresetId: string;
	lockMain?: boolean;
}) => {
	const {
		commitWorkspaceSnapshot,
		createInitialWorkspaceRepository,
		createWorkspaceBranch,
		setWorkspaceMainBranchLocked,
	} = await loadWorkspaceDomainModule();
	const initialPage = createResolvedPageFixture();
	let repository = createInitialWorkspaceRepository(initialPage, "Demo admin");
	const profileId = repository.activeProfileId;
	const seedRevisionId =
		repository.profiles[profileId]?.branches.main.headRevisionId ?? null;

	if (!seedRevisionId) {
		throw new Error("Seed revision not found");
	}

	const branchResult = createWorkspaceBranch(repository, profileId, {
		name: sourceBranch,
		fromRevisionId: seedRevisionId,
		actorLabel: "Demo admin",
	});

	if (!branchResult) {
		throw new Error(`Unable to create ${sourceBranch}`);
	}

	repository = branchResult.repository;

	const sourceCommit = commitWorkspaceSnapshot(
		repository,
		{
			profileId,
			branch: sourceBranch,
			revisionId: null,
		},
		{
			snapshot: withPreset(initialPage, sourcePresetId),
			actorLabel: "Demo admin",
			message: `Commit preset ${sourcePresetId}`,
		},
	);

	if (!sourceCommit) {
		throw new Error(`Unable to seed ${sourceBranch}`);
	}

	repository = sourceCommit.repository;
	repository.profiles[profileId].revisions[sourceCommit.revision.id].createdAt =
		"2026-04-11T00:00:01.000Z";

	const mainCommit = commitWorkspaceSnapshot(
		repository,
		{
			profileId,
			branch: "main",
			revisionId: null,
		},
		{
			snapshot: withPreset(initialPage, "init-landing"),
			actorLabel: "Demo admin",
			message: "Commit preset init-landing",
		},
	);

	if (!mainCommit) {
		throw new Error("Unable to seed main");
	}

	repository = mainCommit.repository;
	repository.profiles[profileId].revisions[mainCommit.revision.id].createdAt =
		"2026-04-11T00:00:02.000Z";

	return lockMain
		? setWorkspaceMainBranchLocked(repository, profileId, true)
		: repository;
};

export const seedWorkspaceRepository = async (
	page: Page,
	repository: WorkspaceRepository,
) => {
	await page.addInitScript(
		({ storageKey, nextRepository }) => {
			window.localStorage.setItem(storageKey, JSON.stringify(nextRepository));
		},
		{
			storageKey: workspaceStorageKey,
			nextRepository: repository,
		},
	);
};
