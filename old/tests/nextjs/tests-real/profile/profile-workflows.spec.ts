import { loginAsSeededAdminViaDialog } from "../support/auth";
import {
	closeWorkspacePanel,
	expectModeQuery,
	gotoWebsite,
	openWorkspacePanel,
} from "../support/photon";
import {
	createBranch,
	createProfile,
	editHeroTitle,
	fetchWorkspaceDashboard,
	openBranch,
	openWorkspaceSurface,
	profileActivateMatcher,
	waitForProfileNamed,
	waitForSelectedProfileId,
	workspaceDashboardMatcher,
} from "../support/profile-workflows";
import { expect, test } from "../support/test";

test("workspace profiles can be created from every available source and activated", async ({
	page,
	request,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);
	await openWorkspacePanel(page);

	await createProfile(page, "Preset Launch Profile", "preset", {
		presetValue: "aurora-current",
	});
	await waitForProfileNamed(page, request, "Preset Launch Profile");
	await createProfile(page, "Template Flow Profile", "template");
	const templateWorkspace = await waitForProfileNamed(
		page,
		request,
		"Template Flow Profile",
	);
	await createProfile(page, "Blank Narrative Profile", "blank");
	await waitForProfileNamed(page, request, "Blank Narrative Profile");

	const templateProfile = templateWorkspace.profiles?.find(
		(profile) => profile.name === "Template Flow Profile",
	);
	expect(templateProfile?.id).toBeTruthy();
	await createProfile(page, "Clone Archive Profile", "clone-profile", {
		cloneValue: templateProfile?.id,
	});

	const workspace = await waitForProfileNamed(
		page,
		request,
		"Clone Archive Profile",
	);
	const profileNames = new Set(
		workspace.profiles?.map((profile) => profile.name),
	);
	expect(profileNames.has("Preset Launch Profile")).toBe(true);
	expect(profileNames.has("Template Flow Profile")).toBe(true);
	expect(profileNames.has("Blank Narrative Profile")).toBe(true);
	expect(profileNames.has("Clone Archive Profile")).toBe(true);

	expect(templateProfile?.key).toBeTruthy();
	const selectTemplateResponse = page.waitForResponse((response) => {
		if (
			response.request().method() !== "GET" ||
			!workspaceDashboardMatcher.test(response.url())
		) {
			return false;
		}

		const url = new URL(response.url());
		return url.searchParams.get("profileId") === (templateProfile?.id ?? null);
	});
	await page
		.getByTestId(`photon-profile-card-${templateProfile?.key}`)
		.click({ force: true });
	await selectTemplateResponse;
	await waitForSelectedProfileId(page, templateProfile?.id ?? "");
	await expect(
		page.locator('[data-testid="photon-workspace-panel"] h2'),
	).toHaveText("Template Flow Profile");
	const activateResponse = page.waitForResponse(
		(response) =>
			response.request().method() === "POST" &&
			profileActivateMatcher.test(response.url()) &&
			response.status() === 200,
	);
	await page.getByTestId("photon-activate-profile").focus();
	await page.getByTestId("photon-activate-profile").press("Enter");
	await activateResponse;

	const activatedWorkspace = await waitForProfileNamed(
		page,
		request,
		"Template Flow Profile",
	);
	const activatedProfile = activatedWorkspace.profiles?.find(
		(profile) => profile.name === "Template Flow Profile",
	);

	await expect
		.poll(
			async () => {
				const dashboard = await fetchWorkspaceDashboard(page, request);
				return dashboard.activeWorkspace?.profileId ?? null;
			},
			{ timeout: 30_000 },
		)
		.toBe(activatedProfile?.id ?? null);
});

test("aurora template profiles open the editable branch head after creation", async ({
	page,
	request,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);
	await gotoWebsite(page, "/en", new URLSearchParams({ mode: "content" }));
	await expectModeQuery(page, "content");
	await openWorkspacePanel(page);

	const profileName = `Aurora Template Editable ${Date.now()}`;
	await createProfile(page, profileName, "template", { templateIndex: 0 });
	const workspace = await waitForProfileNamed(page, request, profileName);
	const profile = workspace.profiles?.find(
		(candidate) => candidate.name === profileName,
	);

	expect(profile?.id).toBeTruthy();
	await waitForSelectedProfileId(page, profile?.id ?? "");
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonBranch") ?? "main")
		.toBe("main");
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonRevision"))
		.toBeNull();
	await expect(page.getByTestId("photon-workspace-readonly-badge")).toHaveCount(
		0,
	);
	await expect(
		page.getByTestId("photon-workspace-readonly-overlay"),
	).toHaveCount(0);

	await closeWorkspacePanel(page);
	await editHeroTitle(page, `aurora-template-editable-${Date.now()}`);
});

test("commerce profile templates render seeded catalog items", async ({
	page,
	request,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);

	const cases = [
		{
			name: `Retail Commerce Template ${Date.now()}`,
			templateValue: "commerce-ready-retail-store",
			heading: /Best sellers ready to ship/i,
			visibleItems: ["Demo Smartphone", "Demo Headset"],
			hiddenItems: ["Demo Consultation"],
			emptyState: /No active products yet/i,
		},
		{
			name: `Service Commerce Template ${Date.now()}`,
			templateValue: "commerce-ready-service-studio",
			heading: /Book a focused service package/i,
			visibleItems: ["Demo Consultation"],
			hiddenItems: ["Demo Smartphone"],
			emptyState: /No active services yet/i,
		},
		{
			name: `Hybrid Commerce Template ${Date.now()}`,
			templateValue: "commerce-ready-hybrid-market",
			heading: /Products and service packages in one cart/i,
			visibleItems: ["Demo Smartphone", "Demo Headset", "Demo Consultation"],
			hiddenItems: [],
			emptyState: /No active offers yet/i,
		},
	];

	for (const commerceCase of cases) {
		await openWorkspacePanel(page);
		await createProfile(page, commerceCase.name, "template", {
			templateValue: commerceCase.templateValue,
		});
		const workspace = await waitForProfileNamed(
			page,
			request,
			commerceCase.name,
		);
		const profile = workspace.profiles?.find(
			(candidate) => candidate.name === commerceCase.name,
		);

		expect(profile?.id).toBeTruthy();
		await waitForSelectedProfileId(page, profile?.id ?? "");
		await closeWorkspacePanel(page);
		await expect(
			page.getByRole("heading", { name: commerceCase.heading }),
		).toBeVisible();

		for (const item of commerceCase.visibleItems) {
			await expect(page.getByText(item).first()).toBeVisible();
		}

		for (const item of commerceCase.hiddenItems) {
			await expect(page.getByText(item)).toHaveCount(0);
		}

		await expect(page.getByText(commerceCase.emptyState)).toHaveCount(0);
		await expect(
			page.getByTestId("photon-workspace-readonly-overlay"),
		).toHaveCount(0);
	}
});

test("workspace branches can be created, switched, and edited through the real frontend", async ({
	page,
	request,
}) => {
	test.setTimeout(180_000);
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);
	await gotoWebsite(page, "/en", new URLSearchParams({ mode: "content" }));
	await expectModeQuery(page, "content");
	await openWorkspacePanel(page);

	await createProfile(page, "Merge Lab Profile", "preset", {
		presetValue: "aurora-current",
	});
	const createdWorkspace = await waitForProfileNamed(
		page,
		request,
		"Merge Lab Profile",
	);
	const mergeProfile = createdWorkspace.profiles?.find(
		(profile) => profile.name === "Merge Lab Profile",
	);
	expect(mergeProfile?.id).toBeTruthy();
	await openWorkspaceSurface(page, {
		profileId: mergeProfile?.id ?? "",
		branch: "main",
	});
	await openWorkspacePanel(page);
	await expect(page.getByTestId("photon-current-branch")).toContainText("main");

	await createBranch(page, "source-branch");
	await openWorkspaceSurface(page, {
		profileId: mergeProfile?.id ?? "",
		branch: "source-branch",
	});
	await editHeroTitle(page, "source-branch-title");

	await openWorkspacePanel(page);
	await openBranch(page, "main");
	await openWorkspaceSurface(page, {
		profileId: mergeProfile?.id ?? "",
		branch: "main",
	});
	await editHeroTitle(page, "main-branch-title");

	await openWorkspacePanel(page);
	await createBranch(page, "review-branch");
	await openWorkspaceSurface(page, {
		profileId: mergeProfile?.id ?? "",
		branch: "review-branch",
	});
	await editHeroTitle(page, "review-branch-title");

	await openWorkspacePanel(page);
	await openBranch(page, "main");
	await openWorkspaceSurface(page, {
		profileId: mergeProfile?.id ?? "",
		branch: "main",
	});
	await expect(
		page.getByRole("heading", { name: "main-branch-title" }),
	).toBeVisible();

	const workspace = await fetchWorkspaceDashboard(page, request);
	const branches = new Set(workspace.branches?.map((branch) => branch.name));

	expect(workspace.activeWorkspace?.profileId).toBe(mergeProfile?.id);
	expect(branches.has("main")).toBe(true);
	expect(branches.has("source-branch")).toBe(true);
	expect(branches.has("review-branch")).toBe(true);
});
