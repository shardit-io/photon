export const getE2eStackPreset = () =>
	process.env.E2E_STACK_PRESET ?? "e2e-compose";

export const isDevComposeStackPreset = () =>
	getE2eStackPreset() === "dev-compose";

export const resolveE2eAppBaseUrl = () =>
	process.env.E2E_BASE_URL ??
	(isDevComposeStackPreset()
		? "http://127.0.0.1:3000"
		: "http://127.0.0.1:3310");

export const resolveE2eApiBaseUrl = () =>
	process.env.API_ENDPOINT ??
	(isDevComposeStackPreset()
		? "http://laravel:8000/api"
		: "http://127.0.0.1:8310/api");
