type SearchParams = Record<string, string | string[] | undefined>;
type PhotonRouteQueryKeys = {
	mode: string;
	profile: string;
	branch: string;
	revision: string;
};

const defaultPhotonRouteQueryKeys: PhotonRouteQueryKeys = {
	mode: "mode",
	profile: "photonProfile",
	branch: "photonBranch",
	revision: "photonRevision",
};

const resolvePhotonRouteQueryKeys = (
	queryKeys?: Partial<PhotonRouteQueryKeys>,
) => ({
	...defaultPhotonRouteQueryKeys,
	...(queryKeys ?? {}),
});

const readSearchParamValue = (value: string | string[] | undefined) =>
	Array.isArray(value) ? value[0] : value;

export const hasWorkspaceSelectionIntent = (
	searchParams: SearchParams,
	queryKeys?: Partial<PhotonRouteQueryKeys>,
) => {
	const resolvedQueryKeys = resolvePhotonRouteQueryKeys(queryKeys);

	Boolean(
		searchParams[resolvedQueryKeys.profile] ??
			searchParams[resolvedQueryKeys.branch] ??
			searchParams[resolvedQueryKeys.revision],
	);
};

export const shouldShowPhotonAdminMetadata = (
	searchParams: SearchParams,
	queryKeys?: Partial<PhotonRouteQueryKeys>,
) => {
	return (
		hasExplicitAdminModeIntent(searchParams, queryKeys) ||
		hasWorkspaceSelectionIntent(searchParams, queryKeys)
	);
};

export const hasExplicitAdminModeIntent = (
	searchParams: SearchParams,
	queryKeys?: Partial<PhotonRouteQueryKeys>,
) => {
	const mode = readSearchParamValue(
		searchParams[resolvePhotonRouteQueryKeys(queryKeys).mode],
	);

	return mode === "builder" || mode === "content";
};

export const shouldRouteToPhotonAdminIntent = (
	searchParams: SearchParams,
	canManage: boolean,
	path?: string[],
	queryKeys?: Partial<PhotonRouteQueryKeys>,
	adminPathPrefix = "/photon-admin",
) => {
	const adminRootSegment = adminPathPrefix
		.split("/")
		.filter(Boolean)[0];

	if (adminRootSegment && path?.[0] === adminRootSegment) {
		return false;
	}

	return (
		canManage &&
		(hasExplicitAdminModeIntent(searchParams, queryKeys) ||
			hasWorkspaceSelectionIntent(searchParams, queryKeys))
	);
};

export const shouldChallengePhotonAdminIntent = (
	searchParams: SearchParams,
	isAuthenticated: boolean,
	path?: string[],
	queryKeys?: Partial<PhotonRouteQueryKeys>,
	adminPathPrefix = "/photon-admin",
) => {
	const adminRootSegment = adminPathPrefix
		.split("/")
		.filter(Boolean)[0];

	if (adminRootSegment && path?.[0] === adminRootSegment) {
		return false;
	}

	return !isAuthenticated && hasExplicitAdminModeIntent(searchParams, queryKeys);
};

export const shouldStripUnauthorizedPhotonAdminIntent = (
	searchParams: SearchParams,
	canManage: boolean,
	isAuthenticated: boolean,
	path?: string[],
	queryKeys?: Partial<PhotonRouteQueryKeys>,
	adminPathPrefix = "/photon-admin",
) => {
	const adminRootSegment = adminPathPrefix
		.split("/")
		.filter(Boolean)[0];

	if (adminRootSegment && path?.[0] === adminRootSegment) {
		return false;
	}

	return (
		isAuthenticated &&
		!canManage &&
		hasExplicitAdminModeIntent(searchParams, queryKeys)
	);
};

export const stripWorkspaceSelectionSearchParams = (
	searchParams: SearchParams,
	queryKeys?: Partial<PhotonRouteQueryKeys>,
) => {
	const resolvedQueryKeys = resolvePhotonRouteQueryKeys(queryKeys);
	const nextSearchParams = { ...searchParams };

	delete nextSearchParams[resolvedQueryKeys.profile];
	delete nextSearchParams[resolvedQueryKeys.branch];
	delete nextSearchParams[resolvedQueryKeys.revision];

	return nextSearchParams;
};

export const stripAdminIntentSearchParams = (
	searchParams: SearchParams,
	queryKeys?: Partial<PhotonRouteQueryKeys>,
) => {
	const resolvedQueryKeys = resolvePhotonRouteQueryKeys(queryKeys);
	const nextSearchParams = stripWorkspaceSelectionSearchParams(
		searchParams,
		queryKeys,
	);
	const mode = readSearchParamValue(nextSearchParams[resolvedQueryKeys.mode]);

	if (mode === "builder" || mode === "content" || mode === "preview") {
		delete nextSearchParams[resolvedQueryKeys.mode];
	}

	return nextSearchParams;
};
