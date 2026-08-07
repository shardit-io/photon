import type { PhotonWorkspaceSelection } from "../api/photon-workspace.models";

export const PHOTON_WORKSPACE_QUERY_KEYS = {
	profile: "photonProfile",
	branch: "photonBranch",
	revision: "photonRevision",
} as const;

type PhotonWorkspaceQueryKeys = {
	profile: string;
	branch: string;
	revision: string;
};

const resolveWorkspaceQueryKeys = (
	queryKeys?: Partial<PhotonWorkspaceQueryKeys>,
): PhotonWorkspaceQueryKeys => ({
	...PHOTON_WORKSPACE_QUERY_KEYS,
	...(queryKeys ?? {}),
});

export const getWorkspaceSelectionFromSearchParams = (
	searchParams: URLSearchParams,
	queryKeys?: Partial<PhotonWorkspaceQueryKeys>,
): Partial<PhotonWorkspaceSelection> => ({
	profileId: searchParams.get(resolveWorkspaceQueryKeys(queryKeys).profile) ?? undefined,
	branch: searchParams.get(resolveWorkspaceQueryKeys(queryKeys).branch) ?? undefined,
	revisionId:
		searchParams.get(resolveWorkspaceQueryKeys(queryKeys).revision) ?? undefined,
});

export const getWorkspaceSelectionFromSearchParamRecord = (
	searchParams: undefined | Record<string, string | string[] | undefined>,
	queryKeys?: Partial<PhotonWorkspaceQueryKeys>,
): Partial<PhotonWorkspaceSelection> => {
	const urlSearchParams = new URLSearchParams();

	for (const [key, value] of Object.entries(searchParams ?? {})) {
		if (typeof value === "string") {
			urlSearchParams.set(key, value);
			continue;
		}

		if (Array.isArray(value) && value[0]) {
			urlSearchParams.set(key, value[0]);
		}
	}

	return getWorkspaceSelectionFromSearchParams(urlSearchParams, queryKeys);
};

export const applyWorkspaceSelectionToSearchParams = (
	searchParams: URLSearchParams,
	selection: PhotonWorkspaceSelection,
	queryKeys?: Partial<PhotonWorkspaceQueryKeys>,
) => {
	const resolvedQueryKeys = resolveWorkspaceQueryKeys(queryKeys);
	searchParams.set(
		resolvedQueryKeys.profile,
		selection.profileId,
	);
	searchParams.set(
		resolvedQueryKeys.branch,
		selection.branch,
	);

	if (selection.revisionId) {
		searchParams.set(
			resolvedQueryKeys.revision,
			selection.revisionId,
		);
	} else {
		searchParams.delete(resolvedQueryKeys.revision);
	}

	return searchParams;
};
