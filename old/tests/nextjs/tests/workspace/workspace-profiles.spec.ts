import { expect, test } from "@playwright/test";
import {
	commitPreset,
	currentPresetSelector,
	findProfileByKey,
	gotoBuilder,
	readWorkspaceRepository,
	resolveBranchHeadRevision,
	type WorkspaceRepository,
	waitForSiteCssVar,
} from "../support/workspace-test-utils";

test("edits the active profile and records history", async ({ page }) => {
	await gotoBuilder(page);
	await commitPreset(page, "init-landing");
	await waitForSiteCssVar(page, "--photon-site-background", "#f8f3ed");

	await expect(page.locator(currentPresetSelector)).toContainText("Init Landing");
	await expect(
		page.locator('[data-testid="photon-history-list"]'),
	).toContainText("Commit preset init-landing");

	const repository = await readWorkspaceRepository(page);
	const headRevision = resolveBranchHeadRevision(
		repository as WorkspaceRepository,
		"primary-website",
		"main",
	);

	expect(headRevision.message).toBe("Commit preset init-landing");
	expect(headRevision.snapshot.site?.settings?.design?.presetId).toBe(
		"init-landing",
	);
});

test("edits an inactive profile independently from the active profile", async ({
	page,
}) => {
	await gotoBuilder(page);
	await page
		.locator('[data-testid="photon-profile-card-campaign-branch-profile"]')
		.click();
	await expect(
		page.locator('[data-testid="photon-workspace-active-badge"]'),
	).toContainText("Inactive");
	await waitForSiteCssVar(page, "--photon-site-background", "#081321");
	await commitPreset(page, "init-landing");
	await waitForSiteCssVar(page, "--photon-site-background", "#f8f3ed");
	await expect(page.locator(currentPresetSelector)).toContainText(
		"Init Landing",
	);

	let repository = (await readWorkspaceRepository(page)) as WorkspaceRepository;
	const inactiveHead = resolveBranchHeadRevision(
		repository,
		"campaign-branch-profile",
		"main",
	);
	const activeHeadBeforeSwitch = resolveBranchHeadRevision(
		repository,
		"primary-website",
		"main",
	);

	expect(inactiveHead.snapshot.site?.settings?.design?.presetId).toBe(
		"init-landing",
	);
	expect(
		activeHeadBeforeSwitch.snapshot.site?.settings?.design?.presetId,
	).not.toBe("init-landing");

	await page
		.locator('[data-testid="photon-profile-card-primary-website"]')
		.click();
	await waitForSiteCssVar(page, "--photon-site-background", "#081321");
	await expect(page.locator(currentPresetSelector)).not.toContainText(
		"Init Landing",
	);

	repository = (await readWorkspaceRepository(page)) as WorkspaceRepository;
	const activeProfile = findProfileByKey(repository, "primary-website");
	expect(repository.activeProfileId).toBe(activeProfile.id);
});

test("creates a cloned profile from a historical revision", async ({
	page,
}) => {
	await gotoBuilder(page);
	await commitPreset(page, "init-landing");

	const repositoryAfterCommit = (await readWorkspaceRepository(
		page,
	)) as WorkspaceRepository;
	const sourceProfile = findProfileByKey(
		repositoryAfterCommit,
		"primary-website",
	);
	const sourceSeedRevisionId = "rev-primary-main-seed";
	const sourceHeadRevisionId = sourceProfile.branches.main.headRevisionId;

	expect(sourceHeadRevisionId).not.toBe(sourceSeedRevisionId);

	await page
		.locator('[data-testid="photon-create-profile-source-mode"]')
		.selectOption("clone-profile");
	await page
		.locator('[data-testid="photon-create-profile-clone"]')
		.selectOption(sourceProfile.id);
	await expect(
		page.locator('[data-testid="photon-create-profile-clone-revision"]'),
	).toBeEnabled();
	await page
		.locator('[data-testid="photon-create-profile-clone-revision"]')
		.selectOption(sourceSeedRevisionId);
	await page
		.locator('[data-testid="photon-create-profile-name"]')
		.fill("Historical Clone");
	await page.locator('[data-testid="photon-create-profile-submit"]').click();

	await expect(page.locator(currentPresetSelector)).toContainText(
		"Aurora Current",
	);

	const repositoryAfterClone = (await readWorkspaceRepository(
		page,
	)) as WorkspaceRepository;
	const clonedProfile = findProfileByKey(
		repositoryAfterClone,
		"historical-clone",
	);
	const clonedHead = resolveBranchHeadRevision(
		repositoryAfterClone,
		"historical-clone",
		"main",
	);

	expect(clonedProfile.source.type).toBe("clone-profile");
	expect(clonedProfile.source.sourceId).toBe(sourceProfile.id);
	expect(clonedProfile.source.sourceRevisionId).toBe(sourceSeedRevisionId);
	expect(clonedHead.snapshot.site?.settings?.design?.presetId).toBe(
		"aurora-current",
	);
	expect(clonedHead.snapshot.site?.settings?.design?.presetId).not.toBe(
		"init-landing",
	);
});
