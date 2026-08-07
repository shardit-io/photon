import {
	getE2eStackPreset,
	resolveE2eApiBaseUrl,
	resolveE2eAppBaseUrl,
} from "./e2e-defaults";

type E2eStackOptions = {
	fetch?: typeof fetch;
};

export const getE2eTestEndpointHeaders = () => {
	const token = process.env.E2E_TEST_ENDPOINT_TOKEN?.trim();

	if (!token) {
		throw new Error(
			"E2E_TEST_ENDPOINT_TOKEN is required for guarded Laravel testing endpoints.",
		);
	}

	return {
		"X-E2E-Test-Token": token,
	};
};

export const createE2eStack = (options: E2eStackOptions = {}) => {
	const fetchAdapter = options.fetch ?? fetch;
	const resetMode =
		process.env.E2E_DB_RESET_MODE ??
		(getE2eStackPreset() === "e2e-compose" ? "each" : "each");
	const appBaseUrl = resolveE2eAppBaseUrl();
	const apiBaseUrl = resolveE2eApiBaseUrl();
	let resetPromise: Promise<void> | null = null;

	const waitForHttp = async (url: string, timeoutMs = 90_000) => {
		const deadline = Date.now() + timeoutMs;

		while (Date.now() < deadline) {
			try {
				const response = await fetchAdapter(url, {
					redirect: "manual",
				});

				if (response.ok || response.status === 307 || response.status === 308) {
					return;
				}
			} catch {}

			await new Promise((resolve) => setTimeout(resolve, 1_000));
		}

		throw new Error(`Timed out waiting for ${url}`);
	};

	const waitForApplicationStack = async () => {
		await waitForHttp(`${apiBaseUrl}/photon/v1/pages/resolve?path=%2F`);
		await waitForHttp(`${apiBaseUrl}/photon/v1/pages?locale=en`);
		await waitForHttp(appBaseUrl);
	};

	const runLaravelDatabaseReset = async () => {
		const response = await fetchAdapter(
			`${apiBaseUrl.replace(/\/api$/, "")}/__testing/reset-database`,
			{
				headers: getE2eTestEndpointHeaders(),
				method: "POST",
			},
		);

		if (!response.ok) {
			throw new Error(
				`Laravel testing database reset returned HTTP ${response.status}. Ensure E2E_ENABLE_TEST_ENDPOINTS=true in the Laravel test compose service.`,
			);
		}

		await waitForApplicationStack();
	};

	const resetLaravelDatabase = async () => {
		if (resetMode === "none") {
			await waitForApplicationStack();
			return;
		}

		if (resetMode === "once") {
			resetPromise ??= runLaravelDatabaseReset();
			await resetPromise;
			return;
		}

		await runLaravelDatabaseReset();
	};

	return {
		getApiBaseUrl: () => apiBaseUrl,
		getAppBaseUrl: () => appBaseUrl,
		resetLaravelDatabase,
		waitForApplicationStack,
		waitForHttp,
	};
};

const stack = createE2eStack();

export const waitForHttp = stack.waitForHttp;
export const waitForApplicationStack = stack.waitForApplicationStack;
export const resetLaravelDatabase = stack.resetLaravelDatabase;
export const getApiBaseUrl = stack.getApiBaseUrl;
export const getAppBaseUrl = stack.getAppBaseUrl;
