import { expect, test } from "@playwright/test";
import {
	applyMerge,
	buildMergeRepository,
	currentPresetSelector,
	expectMergePreviewToRender,
	findProfileByKey,
	gotoBuilder,
	openBranch,
	presetConflictSelector,
	readonlyBadgeSelector,
	readonlyOverlaySelector,
	readWorkspaceRepository,
	seedWorkspaceRepository,
	type WorkspaceRepository,
} from "../support/workspace-test-utils";

test("applies source-branch merges in the workspace UI", async ({ page }) => {
	const repository = await buildMergeRepository({
		sourceBranch: "source-branch",
		sourcePresetId: "init-landing",
	});
	await seedWorkspaceRepository(page, repository);
	await gotoBuilder(page);

	const previousMainBranchState = await page
		.locator('[data-testid="photon-branch-card-main"]')
		.textContent();

	await applyMerge(page, "source-branch", "main", "take_source_branch");
	await openBranch(page, "main");
	await expect(page.locator(currentPresetSelector)).toContainText(
		"Init Landing",
	);
	await expect(
		page.locator('[data-testid="photon-history-list"]'),
	).toContainText("Merge source-branch into main");
	await expect(
		page.locator('[data-testid="photon-branch-card-main"]'),
	).not.toContainText(previousMainBranchState ?? "");
});

test("applies newest-change merges in the workspace UI", async ({ page }) => {
	const repository = await buildMergeRepository({
		sourceBranch: "newest-branch",
		sourcePresetId: "init-landing",
	});
	await seedWorkspaceRepository(page, repository);
	await gotoBuilder(page);

	const previousMainBranchState = await page
		.locator('[data-testid="photon-branch-card-main"]')
		.textContent();

	await applyMerge(page, "newest-branch", "main", "take_newest_change");
	await openBranch(page, "main");
	await expect(page.locator(currentPresetSelector)).toContainText(
		"Init Landing",
	);
	await expect(
		page.locator('[data-testid="photon-history-list"]'),
	).not.toContainText("Merge newest-branch into main");
	await expect(
		page.locator('[data-testid="photon-branch-card-main"]'),
	).toContainText(previousMainBranchState ?? "");
});

test("applies manual conflict resolutions in the workspace UI", async ({
	page,
}) => {
	const repository = await buildMergeRepository({
		sourceBranch: "manual-branch",
		sourcePresetId: "init-landing",
	});
	await seedWorkspaceRepository(page, repository);
	await gotoBuilder(page);

	const previousMainBranchState = await page
		.locator('[data-testid="photon-branch-card-main"]')
		.textContent();

	await page
		.locator('[data-testid="photon-merge-source-branch"]')
		.selectOption("manual-branch");
	await page
		.locator('[data-testid="photon-merge-target-branch"]')
		.selectOption("main");
	await page
		.locator('[data-testid="photon-merge-strategy"]')
		.selectOption("manual");
	await page.locator('[data-testid="photon-merge-preview"]').click();
	await expectMergePreviewToRender(page);
	await expect(page.locator(presetConflictSelector)).toBeVisible();
	await page
		.locator(
			'[data-testid="photon-manual-resolution-custom-site-settings-design-presetId"]',
		)
		.click();
	await page
		.locator(
			'[data-testid="photon-manual-resolution-editor-site-settings-design-presetId"]',
		)
		.fill('"manual-override"');
	await page.locator('[data-testid="photon-merge-apply"]').click();

	await openBranch(page, "main");
	await expect(page.locator(currentPresetSelector)).toContainText("Custom");
	await expect(
		page.locator('[data-testid="photon-history-list"]'),
	).toContainText("Merge manual-branch into main");
	await expect(
		page.locator('[data-testid="photon-branch-card-main"]'),
	).not.toContainText(previousMainBranchState ?? "");
});

test("blocks merge apply while main is locked", async ({ page }) => {
	const repository = await buildMergeRepository({
		sourceBranch: "locked-branch",
		sourcePresetId: "init-landing",
		lockMain: true,
	});
	await seedWorkspaceRepository(page, repository);
	await gotoBuilder(page);

	const lockedHeadRevisionId = await page
		.locator('[data-testid="photon-branch-card-main"]')
		.textContent();

	await expect(page.locator(readonlyBadgeSelector)).toContainText(
		"Main branch locked",
	);
	await expect(
		page.locator('[data-testid="photon-workspace-preset-commit"]'),
	).toBeDisabled();
	await expect(page.locator(readonlyOverlaySelector)).toBeVisible();
	await page
		.locator('[data-testid="photon-merge-source-branch"]')
		.selectOption("locked-branch");
	await page
		.locator('[data-testid="photon-merge-target-branch"]')
		.selectOption("main");
	await page
		.locator('[data-testid="photon-merge-strategy"]')
		.selectOption("take_source_branch");
	await page.locator('[data-testid="photon-merge-preview"]').click();
	await expectMergePreviewToRender(page);
	await expect(
		page.locator('[data-testid="photon-merge-apply"]'),
	).toBeDisabled();
	await expect(
		page.locator('[data-testid="photon-branch-card-main"]'),
	).toContainText(lockedHeadRevisionId ?? "");
});

test("rejects merge apply when the source branch advances after preview", async ({
	page,
}) => {
	await gotoBuilder(page);
	await page
		.locator('[data-testid="photon-create-branch-input"]')
		.fill("stale-source");
	await page.locator('[data-testid="photon-create-branch-submit"]').click();
	await openBranch(page, "stale-source");
	await page
		.locator('[data-testid="photon-workspace-preset-select"]')
		.selectOption("init-landing");
	await page.locator('[data-testid="photon-workspace-preset-commit"]').click();
	await openBranch(page, "main");

	await page
		.locator('[data-testid="photon-merge-source-branch"]')
		.selectOption("stale-source");
	await page
		.locator('[data-testid="photon-merge-target-branch"]')
		.selectOption("main");
	await page
		.locator('[data-testid="photon-merge-strategy"]')
		.selectOption("take_source_branch");
	await page.locator('[data-testid="photon-merge-preview"]').click();
	await expectMergePreviewToRender(page);

	const previewedRepository = (await readWorkspaceRepository(
		page,
	)) as WorkspaceRepository;
	const profile = findProfileByKey(previewedRepository, "primary-website");
	const profileId = profile.id;
	const sourceBranchHeadRevisionId =
		profile.branches["stale-source"]?.headRevisionId ?? null;
	const sourceBranchHead = sourceBranchHeadRevisionId
		? profile.revisions[sourceBranchHeadRevisionId]
		: null;
	const mainHeadBeforeApply = profile.branches.main.headRevisionId ?? null;

	expect(sourceBranchHead).toBeTruthy();
	expect(mainHeadBeforeApply).toBeTruthy();
	if (!sourceBranchHead || !mainHeadBeforeApply) {
		throw new Error("Expected source and target heads to exist");
	}

	await page.evaluate(
		({ nextRepository, nextRevisionId, profileId: nextProfileId }) => {
			const profile = nextRepository.profiles[nextProfileId];
			const previousHeadRevisionId =
				profile.branches["stale-source"].headRevisionId;
			const previousHead = profile.revisions[previousHeadRevisionId];
			profile.revisions[nextRevisionId] = {
				...previousHead,
				id: nextRevisionId,
				branch: "stale-source",
				parents: [previousHeadRevisionId],
				message: "Advance source after preview",
				createdAt: "2026-04-12T00:00:00.000Z",
				changeSummary: [
					{
						path: "pageSettings.page.name",
						action: "updated",
						label: "pageSettings.page.name",
					},
				],
				touchedPaths: ["pageSettings.page.name"],
				snapshot: {
					...previousHead.snapshot,
					pageSettings: {
						page: {
							name: "Source branch changed after preview",
							path: "/",
						},
					},
				},
			};
			profile.branches["stale-source"].headRevisionId = nextRevisionId;
			window.localStorage.setItem(
				"photon:workspace-repository:v1",
				JSON.stringify(nextRepository),
			);
		},
		{
			nextRepository: previewedRepository,
			nextRevisionId: `${sourceBranchHead.id}-advanced`,
			profileId,
		},
	);

	await page.locator('[data-testid="photon-merge-apply"]').click();

	const finalRepository = (await readWorkspaceRepository(
		page,
	)) as WorkspaceRepository;
	const finalProfile = finalRepository.profiles[profileId];
	const finalMainHeadRevisionId =
		finalProfile?.branches.main.headRevisionId ?? null;
	const finalMainHead = finalMainHeadRevisionId
		? finalProfile?.revisions[finalMainHeadRevisionId]
		: null;

	expect(finalMainHeadRevisionId).toBe(mainHeadBeforeApply);
	expect(finalMainHead?.parents).not.toContain(
		`${sourceBranchHead.id}-advanced`,
	);
	await expect(
		page.locator('[data-testid="photon-history-list"]'),
	).not.toContainText("Merge stale-source into main");
});
