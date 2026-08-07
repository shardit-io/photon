import type {
	PhotonDocument,
	PhotonResolvedPage,
	PhotonSearchHighlight,
	PhotonSite,
	PhotonWorkspaceDescriptor,
} from "@init/photon";
import type { PhotonWorkspaceSelection } from "../api/photon-workspace.models";
import {
	PHOTON_SEARCH_OCCURRENCE_PARAM,
	PHOTON_SEARCH_QUERY_PARAM,
	PHOTON_SEARCH_TARGET_PARAM,
} from "../constants";

type PhotonSdkSearchParams = {
	get(name: string): null | string;
};

export type PhotonSdkInterfaceLocale = string;

export type PhotonSdkMessageCatalog = Record<string, Record<string, unknown>>;
export type PhotonSdkDynamicMessageCatalog = ReadonlyMap<
	string,
	Record<string, unknown>
>;

const SITE_SHELL_BLOCK_TYPES = new Set([
	"site-header-shell",
	"site-footer-shell",
]);

export const resolvePhotonSdkInterfaceLocale = (
	candidate: null | string | undefined,
	routeLocale: string,
	supportedInterfaceLocales: readonly string[],
): PhotonSdkInterfaceLocale | null => {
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

	return supportedInterfaceLocales[0] ?? null;
};

export const readPhotonSdkMessage = (
	messages: Record<string, unknown>,
	key: string,
	fallback?: string,
) => {
	const segments = key.split(".");
	let current: unknown = messages;

	for (const segment of segments) {
		if (
			typeof current !== "object" ||
			current === null ||
			!(segment in current)
		) {
			return fallback ?? key;
		}

		current = (current as Record<string, unknown>)[segment];
	}

	return typeof current === "string" && current.trim() !== ""
		? current
		: (fallback ?? key);
};

export const primePhotonSdkMessages = (
	dynamicMessages: Map<string, Record<string, unknown>>,
	locale: null | string | undefined,
	messages: null | Record<string, unknown> | undefined,
) => {
	if (!locale || !messages || typeof messages !== "object") {
		return false;
	}

	dynamicMessages.set(locale, messages);
	return true;
};

export const shouldLoadPhotonSdkMessages = ({
	staticMessages,
	dynamicMessages,
	locale,
}: {
	staticMessages: PhotonSdkMessageCatalog;
	dynamicMessages: PhotonSdkDynamicMessageCatalog;
	locale: null | string | undefined;
}) => {
	if (!locale) {
		return false;
	}

	return staticMessages[locale] === undefined && !dynamicMessages.has(locale);
};

export const resolvePhotonSdkMessages = ({
	staticMessages,
	dynamicMessages,
	locale,
	defaultLocale,
}: {
	staticMessages: PhotonSdkMessageCatalog;
	dynamicMessages: PhotonSdkDynamicMessageCatalog;
	locale: string;
	defaultLocale: string;
}) =>
	staticMessages[locale] ??
	dynamicMessages.get(locale) ??
	staticMessages[defaultLocale] ??
	dynamicMessages.get(defaultLocale) ??
	{};

export const clonePhotonSdkValue = <Value>(value: Value): Value =>
	JSON.parse(JSON.stringify(value)) as Value;

export const resolvePhotonSdkShellSafeDocument = (
	document: PhotonDocument,
	site: PhotonSite,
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

export const normalizePhotonSdkResolvedPage = (
	resolvedPage: PhotonResolvedPage,
): PhotonResolvedPage => {
	return {
		...resolvedPage,
		document: resolvePhotonSdkShellSafeDocument(
			resolvedPage.document,
			resolvedPage.site,
		),
	};
};

export const buildPhotonSdkWorkspaceSelection = (
	workspace: null | PhotonWorkspaceDescriptor,
): null | PhotonWorkspaceSelection =>
	workspace
		? {
				profileId: workspace.ref.profileId,
				branch: workspace.ref.branch,
				revisionId: workspace.ref.revisionId ?? null,
			}
		: null;

export const resolvePhotonSdkSearchHighlight = (
	searchParams: null | PhotonSdkSearchParams,
): null | PhotonSearchHighlight => {
	const query = searchParams?.get(PHOTON_SEARCH_QUERY_PARAM)?.trim();
	const targetId = searchParams?.get(PHOTON_SEARCH_TARGET_PARAM);
	const rawOccurrence =
		searchParams?.get(PHOTON_SEARCH_OCCURRENCE_PARAM) ?? "0";
	const occurrence = Number.parseInt(rawOccurrence, 10);

	if (!query || !targetId || Number.isNaN(occurrence) || occurrence < 0) {
		return null;
	}

	return {
		query,
		targetId,
		occurrence,
	};
};
