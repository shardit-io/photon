import {
	createAuthAxiosClient,
	ensureVisitorSession,
	VISITOR_SESSION_COOKIE,
	VISITOR_SESSION_HEADER,
} from "@init/auth";

const backendApi = createAuthAxiosClient({
	ensureVisitorSession,
	visitorSessionCookieName: VISITOR_SESSION_COOKIE,
	visitorSessionHeaderName: VISITOR_SESSION_HEADER,
});

const trimTrailingSlashes = (value: string) => value.replace(/\/+$/, "");

const getConfiguredApiBaseUrl = () =>
	process.env.API_ENDPOINT ??
	process.env.NEXT_PUBLIC_API_ENDPOINT ??
	getApiBaseUrl();

export const resolveBackendOriginUrl = (apiBaseUrl?: string) => {
	if (!apiBaseUrl) {
		return undefined;
	}

	const trimmed = trimTrailingSlashes(apiBaseUrl);

	if (trimmed.endsWith("/api")) {
		return trimmed.slice(0, -"/api".length);
	}

	return trimmed;
};

export const api = backendApi.api;
export const getApiBaseUrl = backendApi.getApiBaseUrl;
export const getBackendOriginUrl = () =>
	resolveBackendOriginUrl(getConfiguredApiBaseUrl());
export const getApiUrl = backendApi.getApiUrl;
export const getPhotonRequestLocale = backendApi.getRequestLocale;
export const setPhotonRequestLocale = backendApi.setRequestLocale;
