import {
	getAuthenticatedApiHeaders,
	loginAsSeededAdminViaDialog,
} from "../support/auth";
import { gotoWebsite, openWorkspacePanel } from "../support/photon";
import { getApiBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

const createProfileMatcher = /\/photon-profiles\/v1\/profiles$/;

test("workspace create-profile payload from the frontend surface succeeds via direct api replay", async ({
	page,
	request,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);
	await openWorkspacePanel(page);
	await expect(page.getByTestId("photon-create-profile-name")).not.toHaveValue(
		"",
	);
	await expect(page.getByTestId("photon-create-profile-submit")).toBeEnabled();

	const createResponsePromise = page.waitForResponse(
		(response) =>
			response.request().method() === "POST" &&
			createProfileMatcher.test(response.url()),
	);

	await page.getByTestId("photon-create-profile-submit").click();

	const createResponse = await createResponsePromise;
	const createRequest = createResponse.request();
	const payload = createRequest.postDataJSON() as Record<string, unknown>;

	expect(createResponse.status()).toBe(201);
	expect(payload.name).toBeTruthy();
	expect(payload.source).toBeTruthy();
	expect(payload.tree).toBeTruthy();

	const firstResult = (await createResponse.json()) as {
		profile?: { key?: string; name?: string };
	};

	expect(firstResult.profile?.name).toBe(payload.name);
	expect(firstResult.profile?.key).toBeTruthy();

const replayUrl = new URL(createResponse.url());
	const backendPath = replayUrl.pathname
		.replace(/^\/api\/backend\/?/, "")
		.replace(/^\/api\/?/, "");
	const replayResponse = await request.post(
		`${getApiBaseUrl()}/${backendPath}`,
		{
			data: payload,
			headers: await getAuthenticatedApiHeaders(page),
		},
	);

	expect(replayResponse.status()).toBe(201);

	const replayResult = (await replayResponse.json()) as {
		profile?: { key?: string; name?: string };
	};

	expect(replayResult.profile?.name).toBe(payload.name);
	expect(replayResult.profile?.key).toBeTruthy();
	expect(replayResult.profile?.key).not.toBe(firstResult.profile?.key);
});
