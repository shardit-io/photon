import { loginAsSeededAdminByCookie } from "../support/auth";
import { getApiBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

type WorkspaceDashboardPayload = {
	workspace?: {
		profileId?: string;
	};
	activeWorkspace?: {
		profileId?: string;
	};
	profile?: {
		id?: string;
	};
	profiles?: Array<{
		id?: string;
	}>;
};

const withNavigationRetry = async <T,>(
	action: () => Promise<T>,
	attempts = 5,
): Promise<T> => {
	let lastError: unknown;

	for (let attempt = 0; attempt < attempts; attempt += 1) {
		try {
			return await action();
		} catch (error) {
			lastError = error;

			if (!String(error).includes("Execution context was destroyed")) {
				throw error;
			}
		}
	}

	throw lastError;
};

test("admin builder keeps the server document on first paint until a local draft is restored explicitly", async ({
	baseURL,
	page,
	request,
}) => {
	const token = await loginAsSeededAdminByCookie({ baseURL, page, request });
	const workspaceResponse = await request.get(
		`${getApiBaseUrl()}/photon-profiles/v1/workspace`,
		{
			headers: {
				Authorization: `Bearer ${token}`,
			},
		},
	);
	expect(workspaceResponse.ok()).toBe(true);

	const workspace =
		(await workspaceResponse.json()) as WorkspaceDashboardPayload;
	const profileId =
		workspace.workspace?.profileId ??
		workspace.activeWorkspace?.profileId ??
		workspace.profile?.id ??
		workspace.profiles?.[0]?.id;
	const heroTitle = "Редактируйте реальный сайт, а не отдельную админскую копию";

	expect(profileId, "expected an editable workspace profile").toBeTruthy();

	if (!profileId) {
		throw new Error("Expected an editable workspace profile id");
	}

	const adminPath = `/ru/photon-admin?mode=builder&photonProfile=${encodeURIComponent(
		profileId,
	)}&photonBranch=main`;
	const ssrResponse = await request.get(`${baseURL}${adminPath}`, {
		headers: {
			Cookie: `token=${token}`,
		},
	});
	expect(ssrResponse.ok()).toBe(true);
	expect(await ssrResponse.text()).toContain(heroTitle);

	await page.goto(adminPath, { waitUntil: "domcontentloaded" });
	await expect(page.getByText(heroTitle, { exact: true }).first()).toBeVisible();

	const draftStorageKey = await withNavigationRetry(() =>
		page.evaluate(async () => {
			const keys = await new Promise<string[]>((resolve, reject) => {
				const request = indexedDB.open("photon-studio");

				request.onerror = () => reject(request.error);
				request.onsuccess = () => {
					const database = request.result;
					const transaction = database.transaction("values", "readonly");
					const store = transaction.objectStore("values");
					const keysRequest = store.getAllKeys();

					keysRequest.onerror = () => reject(keysRequest.error);
					keysRequest.onsuccess = () =>
						resolve(keysRequest.result.map((value) => String(value)));
				};
			});
			const modeKey = keys.find((key) => key.endsWith(":mode")) ?? null;

			return modeKey ? modeKey.slice(0, -":mode".length) : null;
		}),
	);

	expect(draftStorageKey, "expected the admin runtime to persist a draft key").toBeTruthy();

	if (!draftStorageKey) {
		throw new Error("Expected the admin runtime to expose a draft storage key");
	}

	await withNavigationRetry(() =>
		page.evaluate(
			async ({ draftStorageKey, profileId }) => {
				await new Promise<void>((resolve, reject) => {
					const request = indexedDB.open("photon-studio");

					request.onerror = () => reject(request.error);
					request.onsuccess = () => {
						const database = request.result;
						const transaction = database.transaction("values", "readwrite");
						const store = transaction.objectStore("values");

						store.put(
							{
								workspaceKey: `${profileId}:main:head`,
								document: {
									id: "photon-home",
									name: "Recovered local draft",
									route: "/",
									updatedAt: "2026-06-11T00:00:00.000Z",
									blocks: [],
								},
								site: {
									settings: {},
									regions: {},
								},
							},
							`${draftStorageKey}:${profileId}:main:head`,
						);

						transaction.oncomplete = () => resolve();
						transaction.onerror = () => reject(transaction.error);
						transaction.onabort = () => reject(transaction.error);
					};
				});
			},
			{
				draftStorageKey,
				profileId,
			},
		),
	);

	await page.reload({ waitUntil: "domcontentloaded" });

	const heroHeading = page.getByText(heroTitle, { exact: true }).first();
	await expect(heroHeading).toBeVisible();
	await expect(page.getByTestId("photon-recovered-draft-dialog")).toBeVisible();
	await page.waitForTimeout(1000);
	await expect(heroHeading).toBeVisible();
	await expect(page.getByTestId("photon-recovered-draft-dialog")).toBeVisible();

	await page.getByTestId("photon-recovered-draft-restore").click();

	await expect(page.getByTestId("photon-recovered-draft-dialog")).toHaveCount(0);
	await expect(heroHeading).toHaveCount(0);
});
