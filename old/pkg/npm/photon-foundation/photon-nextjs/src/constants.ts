export const PHOTON_AUTOSAVE_STORAGE_KEY = "photon:autosave-enabled";

export const PHOTON_CONTENT_LOCALE_PARAM = "contentLocale";
export const PHOTON_INTERFACE_LOCALE_STORAGE_KEY = "photon:interface-locale";

export const PHOTON_SEARCH_QUERY_PARAM = "photon-search-query";
export const PHOTON_SEARCH_TARGET_PARAM = "photon-search-target";
export const PHOTON_SEARCH_OCCURRENCE_PARAM = "photon-search-occurrence";

export const getPhotonDraftStorageKey = (pathname: string, locale: string) => {
	const normalizedPath = pathname.trim();
	const normalizedLocale = locale.trim().toLowerCase() || "default";

	if (!normalizedPath || normalizedPath === "/") {
		return `photon:draft:${normalizedLocale}:home`;
	}

	return `photon:draft:${normalizedLocale}:${normalizedPath
		.replace(/^\/+/, "")
		.replace(/\/+$/, "")
		.replace(/[^a-zA-Z0-9/-]+/g, "-")}`;
};

export const getPhotonStudioPreferenceScopeKey = (
	pathname: string,
	locale: string,
	selection?:
		| null
		| {
				profileId: string;
				branch: string;
				revisionId?: null | string;
		  },
) =>
	`${getPhotonDraftStorageKey(pathname, locale)}:${selection?.profileId ?? "default"}:${selection?.branch ?? "main"}:${selection?.revisionId ?? "head"}`;
