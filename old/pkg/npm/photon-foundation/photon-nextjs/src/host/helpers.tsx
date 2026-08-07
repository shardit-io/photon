import type {
	PhotonHostInterfaceLocale,
	PhotonHostWorkspaceDashboard,
	PhotonHostWorkspaceDescriptor,
	PhotonHostWorkspaceSelection,
} from "./types";

type PhotonHostBlock = {
	type: string;
};

type PhotonHostDocument = {
	blocks: PhotonHostBlock[];
};

type PhotonHostSite = {
	regions: Record<
		string,
		{
			document: PhotonHostDocument;
		}
	>;
};

type PhotonHostResolvedPage = {
	document: PhotonHostDocument;
	site: PhotonHostSite;
};

type PhotonHostSearchHighlight = {
	query: string;
	targetId: string;
	occurrence: number;
};

const PHOTON_SEARCH_QUERY_PARAM = "photon-search-query";
const PHOTON_SEARCH_TARGET_PARAM = "photon-search-target";
const PHOTON_SEARCH_OCCURRENCE_PARAM = "photon-search-occurrence";

export const photonHostInterfaceLocales = [
	{ code: "ru", label: "RU" },
	{ code: "en", label: "EN" },
] as const;

const SITE_SHELL_BLOCK_TYPES = new Set([
	"site-header-shell",
	"site-footer-shell",
]);

export const photonHostPreservedQueryParamKeys = new Set([
	"photonProfile",
	"photonBranch",
	"photonRevision",
	"mode",
	"contentLocale",
]);

export const preservePhotonHostSearchParams = (
	currentParams: URLSearchParams,
	targetPathname: string,
) => {
	const nextParams = new URLSearchParams();

	currentParams.forEach((value, key) => {
		if (photonHostPreservedQueryParamKeys.has(key)) {
			nextParams.append(key, value);
		}
	});

	if (targetPathname === "/checkout") {
		const checkoutStep = currentParams.get("checkoutStep");

		if (checkoutStep) {
			nextParams.set("checkoutStep", checkoutStep);
		}
	}

	return nextParams;
};

export const isPhotonHostInterfaceLocale = (
	value: string,
	supportedLocales?: readonly string[],
): value is PhotonHostInterfaceLocale => {
	if (!supportedLocales) {
		return value === "en" || value === "ru";
	}
	return supportedLocales.includes(value.toLowerCase().trim());
};

export const resolvePhotonHostInterfaceLocale = (
	candidate: null | string | undefined,
	routeLocale: string,
	supportedInterfaceLocales: readonly string[] = ["ru", "en"],
): PhotonHostInterfaceLocale => {
	const normalized = candidate?.trim().toLowerCase();
	if (
		typeof normalized === "string" &&
		normalized.length > 0 &&
		supportedInterfaceLocales.includes(normalized)
	) {
		return normalized;
	}

	const normalizedRouteLocale = routeLocale?.trim().toLowerCase();
	if (
		typeof normalizedRouteLocale === "string" &&
		normalizedRouteLocale.length > 0 &&
		supportedInterfaceLocales.includes(normalizedRouteLocale)
	) {
		return normalizedRouteLocale;
	}

	return supportedInterfaceLocales[0] ?? "ru";
};

export const resolvePhotonHostRouteLocale = (
	candidate: null | string | undefined,
	fallbackLocale: string,
	supportedRouteLocales: readonly string[],
) => {
	const normalizedCandidate = candidate?.trim().toLowerCase();

	if (
		normalizedCandidate &&
		supportedRouteLocales.includes(normalizedCandidate)
	) {
		return normalizedCandidate;
	}

	return fallbackLocale;
};

export const resolvePhotonHostShellSafeDocument = (
	document: PhotonHostDocument,
	site: PhotonHostSite,
) => {
	if (Object.keys(site.regions).length === 0) {
		return document;
	}

	return {
		...document,
		blocks: document.blocks.filter(
			(block) => !SITE_SHELL_BLOCK_TYPES.has(block.type),
		),
	};
};

export const normalizePhotonHostResolvedPage = <T extends PhotonHostResolvedPage>(
	resolvedPage: T,
): T => {
	return {
		...resolvedPage,
		document: resolvePhotonHostShellSafeDocument(
			resolvedPage.document,
			resolvedPage.site,
		),
	} as T;
};

export const resolvePhotonHostCurrentWorkspace = (
	dashboard: PhotonHostWorkspaceDashboard,
): null | PhotonHostWorkspaceDescriptor => {
	const workspace = dashboard?.workspace;

	if (!workspace) {
		return null;
	}

	const isReadonlyRevision =
		dashboard?.capabilities?.isReadonlyRevision === true;

	return {
		...workspace,
		ref: {
			profileId: workspace.ref.profileId,
			branch: workspace.ref.branch,
			...(isReadonlyRevision && workspace.ref.revisionId
				? { revisionId: workspace.ref.revisionId }
				: {}),
			readonly: isReadonlyRevision,
		},
		revisionLabel: isReadonlyRevision
			? (workspace.revisionLabel ?? null)
			: null,
		readonlyReason: isReadonlyRevision
			? (workspace.readonlyReason ?? "revision")
			: null,
	};
};

export const buildPhotonHostWorkspaceSelection = (
	workspace: null | PhotonHostWorkspaceDescriptor | undefined,
): null | PhotonHostWorkspaceSelection =>
	workspace
		? {
				profileId: workspace.ref.profileId,
				branch: workspace.ref.branch,
				revisionId: workspace.ref.revisionId ?? null,
			}
		: null;

export const shouldHydratePhotonHostResolvedPage = ({
	isDemoAccess,
	currentSelection,
	canApplyInitialResolvedPage,
	currentHeadRevisionId,
	initialWorkspace,
}: {
	isDemoAccess: boolean;
	currentSelection: null | PhotonHostWorkspaceSelection;
	canApplyInitialResolvedPage: boolean;
	currentHeadRevisionId: null | string;
	initialWorkspace?: null | PhotonHostWorkspaceDescriptor;
}) => {
	if (isDemoAccess) {
		return true;
	}

	if (currentSelection === null) {
		return false;
	}

	if (!canApplyInitialResolvedPage) {
		return true;
	}

	const initialHeadRevisionId = initialWorkspace?.headRevisionId ?? null;

	return (
		currentHeadRevisionId !== null &&
		initialHeadRevisionId !== null &&
		currentHeadRevisionId !== initialHeadRevisionId
	);
};

export const getPhotonHostWorkspaceSelectionFromSearchParams = (
	searchParams: URLSearchParams,
	queryKeys: {
		profile: string;
		branch: string;
		revision: string;
	},
): null | PhotonHostWorkspaceSelection => {
	const profileId = searchParams.get(queryKeys.profile)?.trim();

	if (!profileId) {
		return null;
	}

	const branch = searchParams.get(queryKeys.branch)?.trim() || "main";
	const revisionId = searchParams.get(queryKeys.revision)?.trim() || null;

	return {
		profileId,
		branch,
		revisionId,
	};
};

export const resolvePhotonHostSearchHighlight = (
	searchParams: URLSearchParams,
) => {
	const query = searchParams.get(PHOTON_SEARCH_QUERY_PARAM)?.trim();
	const targetId = searchParams.get(PHOTON_SEARCH_TARGET_PARAM);
	const rawOccurrence =
		searchParams.get(PHOTON_SEARCH_OCCURRENCE_PARAM) ?? "0";
	const occurrence = Number.parseInt(rawOccurrence, 10);

	if (!query || !targetId || Number.isNaN(occurrence) || occurrence < 0) {
		return null;
	}

	return {
		query,
		targetId,
		occurrence,
	} satisfies PhotonHostSearchHighlight;
};

export const applyPhotonHostWorkspaceSelectionToSearchParams = (
	searchParams: URLSearchParams,
	selection: PhotonHostWorkspaceSelection,
	queryKeys: {
		profile: string;
		branch: string;
		revision: string;
	},
) => {
	searchParams.set(queryKeys.profile, selection.profileId);
	searchParams.set(queryKeys.branch, selection.branch);

	if (selection.revisionId) {
		searchParams.set(queryKeys.revision, selection.revisionId);
	} else {
		searchParams.delete(queryKeys.revision);
	}

	return searchParams;
};
