import { firstEnabledOptionValue, getAuthenticatedApiHeaders } from "./auth";
import {
	activateEditableTextInput,
	closeWorkspacePanel,
	expectModeQuery,
	gotoWebsite,
} from "./photon";
import { expect } from "./test";

const heroTitlePath = "hero-spotlight::title";
export const profilesCreateMatcher = /\/photon-profiles\/v1\/profiles$/;
export const profileActivateMatcher =
	/\/photon-profiles\/v1\/profiles\/[^/]+\/activate$/;
const profileBranchCreateMatcher =
	/\/photon-profiles\/v1\/profiles\/[^/]+\/branches$/;
export const workspaceDashboardMatcher =
	/\/photon-profiles\/v1\/workspace(?:\?|$)/;
const pageSaveMatcher = /\/photon\/v1\/pages\//;

export const fetchWorkspaceDashboard = async (
	page: Parameters<typeof getAuthenticatedApiHeaders>[0],
	request: {
		get: (
			url: string,
			options: { headers: Record<string, string> },
		) => Promise<{ ok: () => boolean; json: () => Promise<unknown> }>;
	},
) => {
	const response = await request.get(
		`${process.env.API_ENDPOINT ?? "http://127.0.0.1:8310/api"}/photon-profiles/v1/workspace`,
		{
			headers: await getAuthenticatedApiHeaders(page),
		},
	);
	expect(response.ok()).toBe(true);

	return (await response.json()) as {
		activeWorkspace?: { profileId?: string };
		branch?: { headRevisionId?: string; name?: string };
		branches?: Array<{
			headRevisionId?: string;
			isMain?: boolean;
			name: string;
		}>;
		currentPresetId?: null | string;
		history?: Array<{ id: string; message: string }>;
		profile?: { id: string; name: string };
		profiles?: Array<{
			activeBranch: string;
			id: string;
			key: string;
			name: string;
		}>;
		workspace?: {
			branch?: string;
			profileId?: string;
			revisionId?: null | string;
		};
	};
};

export const waitForProfileNamed = async (
	page: Parameters<typeof getAuthenticatedApiHeaders>[0],
	request: Parameters<typeof fetchWorkspaceDashboard>[1],
	name: string,
) => {
	await expect
		.poll(async () => {
			const workspace = await fetchWorkspaceDashboard(page, request);
			return (
				workspace.profiles?.some((profile) => profile.name === name) ?? false
			);
		})
		.toBe(true);

	return fetchWorkspaceDashboard(page, request);
};

export const waitForSelectedProfileId = async (
	page: Parameters<typeof gotoWebsite>[0],
	profileId: string,
) => {
	await expect
		.poll(async () => {
			return new URL(page.url()).searchParams.get("photonProfile");
		})
		.toBe(profileId);
};

export const createProfile = async (
	page: Parameters<typeof gotoWebsite>[0],
	name: string,
	mode: "blank" | "clone-profile" | "preset" | "template",
	options?: {
		cloneRevisionValue?: string;
		cloneValue?: string;
		presetValue?: string;
		templateIndex?: number;
		templateValue?: string;
	},
) => {
	const sourceMode = page.getByTestId("photon-create-profile-source-mode");
	const nameInput = page.getByTestId("photon-create-profile-name");
	const submitButton = page.getByTestId("photon-create-profile-submit");

	await expect(sourceMode).toBeVisible();
	await expect(sourceMode).toBeEnabled();
	await sourceMode.selectOption(mode);

	if (mode === "preset") {
		const presetSelect = page.getByTestId("photon-create-profile-preset");

		await expect(presetSelect).toBeVisible();
		await expect(presetSelect).toBeEnabled();
		await presetSelect.selectOption(options?.presetValue ?? "aurora-current");
	}

	if (mode === "template") {
		const templateSelect = page.getByTestId("photon-create-profile-template");

		await expect(templateSelect).toBeVisible();
		await expect(templateSelect).toBeEnabled();

		if (options?.templateValue) {
			await templateSelect.selectOption(options.templateValue);
		} else {
			await templateSelect.selectOption({ index: options?.templateIndex ?? 0 });
		}
	}

	if (mode === "clone-profile") {
		const cloneSelect = page.getByTestId("photon-create-profile-clone");

		await expect(cloneSelect).toBeVisible();
		await expect(cloneSelect).toBeEnabled();

		if (options?.cloneValue) {
			await cloneSelect.selectOption(options.cloneValue);
		} else {
			await cloneSelect.selectOption({ index: 0 });
		}
		await expect(
			page.getByTestId("photon-create-profile-clone-revision"),
		).toBeEnabled();
		await page
			.getByTestId("photon-create-profile-clone-revision")
			.selectOption(
				options?.cloneRevisionValue ??
					(await firstEnabledOptionValue(
						page.getByTestId("photon-create-profile-clone-revision"),
					)),
			);
	}

	await expect(nameInput).toBeVisible();
	await expect(nameInput).toBeEnabled();
	await nameInput.fill(name);
	await expect(submitButton).toBeVisible();
	await expect(submitButton).toBeEnabled();

	let response: Awaited<ReturnType<typeof page.waitForResponse>> | null = null;
	let lastError: unknown = null;

	for (let attempt = 0; attempt < 3; attempt += 1) {
		const createResponse = page.waitForResponse(
			(candidate) =>
				candidate.request().method() === "POST" &&
				profilesCreateMatcher.test(candidate.url()),
			{ timeout: 10_000 },
		);

		await expect(submitButton).toBeEnabled();
		await submitButton.click();

		response = await createResponse.catch((error: unknown) => {
			lastError = error;
			return null;
		});

		if (response) {
			break;
		}
	}

	if (!response) {
		const diagnostics = await page
			.getByTestId("photon-workspace-panel")
			.textContent({ timeout: 1000 })
			.catch(() => "");
		const isDisabled = await submitButton
			.isDisabled({ timeout: 1000 })
			.catch(() => null);

		throw new Error(
			`Timed out waiting for profile create POST. submitDisabled=${String(
				isDisabled,
			)} panelText=${JSON.stringify(diagnostics)} cause=${String(lastError)}`,
		);
	}

	const responseBody = await response.text().catch(() => "<unreadable>");

	expect(response.status(), `profile create failed: ${responseBody}`).toBe(201);
	await expect(submitButton).toHaveText("Create profile");
};

export const openBranch = async (
	page: Parameters<typeof gotoWebsite>[0],
	branchName: string,
) => {
	const branchResponse = page
		.waitForResponse(
			(response) => {
				if (
					response.request().method() !== "GET" ||
					!workspaceDashboardMatcher.test(response.url())
				) {
					return false;
				}

				const url = new URL(response.url());
				return url.searchParams.get("branch") === branchName;
			},
			{ timeout: 15_000 },
		)
		.catch(() => null);

	await page.getByTestId(`photon-branch-card-${branchName}`).click();
	await branchResponse;
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonBranch") ?? "main")
		.toBe(branchName);
	await expect(page.getByTestId("photon-current-branch")).toContainText(
		branchName,
	);
};

export const createBranch = async (
	page: Parameters<typeof gotoWebsite>[0],
	branchName: string,
) => {
	const branchResponse = page.waitForResponse(
		(response) =>
			response.request().method() === "POST" &&
			profileBranchCreateMatcher.test(response.url()) &&
			response.status() === 201,
	);

	await page.getByTestId("photon-create-branch-input").fill(branchName);
	await page.getByTestId("photon-create-branch-submit").click({ force: true });
	await branchResponse;
	await expect(page.getByTestId("photon-current-branch")).toContainText(
		branchName,
	);
};

export const openWorkspaceSurface = async (
	page: Parameters<typeof gotoWebsite>[0],
	selection: { branch: string; profileId: string },
) => {
	const searchParams = new URLSearchParams({
		mode: "content",
		photonProfile: selection.profileId,
		photonBranch: selection.branch,
	});
	await gotoWebsite(page, "/en", searchParams);
	await expectModeQuery(page, "content");
	await expect(
		page.locator(`[data-photon-search-target="${heroTitlePath}"]`).first(),
	).toBeVisible();
	await closeWorkspacePanel(page);
};

const waitForSuccessfulPageSave = async (
	page: Parameters<typeof gotoWebsite>[0],
	trigger: () => Promise<void>,
) => {
	const saveResponse = page.waitForResponse(
		(response) =>
			response.request().method() === "PUT" &&
			pageSaveMatcher.test(response.url()) &&
			response.status() === 200,
	);

	await trigger();
	await saveResponse;
	await page.waitForTimeout(250);
};

export const editHeroTitle = async (
	page: Parameters<typeof gotoWebsite>[0],
	nextTitle: string,
) => {
	const currentUrl = new URL(page.url());

	if (currentUrl.searchParams.get("mode") !== "content") {
		currentUrl.searchParams.set("mode", "content");
		await gotoWebsite(page, currentUrl.pathname, currentUrl.searchParams);
		await expectModeQuery(page, "content");
	}

	for (let attempt = 0; attempt < 4; attempt += 1) {
		try {
			await closeWorkspacePanel(page);
			const input = await activateEditableTextInput(page, heroTitlePath);
			await input.fill(nextTitle, { timeout: 5_000 });
			await expect(input).toHaveValue(nextTitle, { timeout: 5_000 });
			await page.mouse.click(24, 200);
			await expect(page.getByRole("heading", { name: nextTitle })).toBeVisible({
				timeout: 5_000,
			});
			break;
		} catch (error) {
			if (attempt === 3) {
				throw error;
			}

			await page.waitForTimeout(500);
		}
	}

	await waitForSuccessfulPageSave(page, async () => {
		await page
			.getByRole("button", { name: /Draft pending|Saving|Saved/ })
			.click();
	});
	await expect(page.getByRole("heading", { name: nextTitle })).toBeVisible();
};
