import { resolvePhotonAccess } from "@init/photon/sdk";
import {
	shouldChallengePhotonAdminIntent,
	shouldRouteToPhotonAdminIntent,
	shouldStripUnauthorizedPhotonAdminIntent,
	stripAdminIntentSearchParams,
} from "./admin-intent-policy";
import { PHOTON_NOT_FOUND_ROUTE } from "./not-found-document";
import type { PublicPhotonResolvedPage } from "./public-page-projection";
import { toPublicPhotonResolvedPage } from "./public-page-projection";
import {
	buildLocalizedRedirectHref,
	buildPathnameFromSegments,
	type PhotonRouteSearchParams,
} from "./route-url";
import type { PhotonAppPublicPageAccessGuard } from "../app-config";

type AuthStateLike = {
	user?: {
		permissions?: string[] | null;
		role?: string | null;
	} | null;
} | null;

type PublicRouteResolvablePage = Parameters<
	typeof toPublicPhotonResolvedPage
>[0];

type SiteLocaleEntry = {
	code: string;
	status?: "active" | "draft" | "inactive";
};

const readSiteLocaleEntries = (
	site: { settings?: unknown } | null | undefined,
): SiteLocaleEntry[] => {
	const settings = site?.settings as Record<string, unknown> | undefined;
	const raw = settings?.locales as
		| { items?: unknown }
		| SiteLocaleEntry[]
		| undefined;
	const items = Array.isArray(raw)
		? raw
		: raw && typeof raw === "object" && "items" in raw && Array.isArray(raw.items)
			? (raw.items as SiteLocaleEntry[])
			: [];
	return items.filter(
		(item): item is SiteLocaleEntry =>
			typeof item === "object" &&
			item !== null &&
			typeof (item as SiteLocaleEntry).code === "string",
	);
};

/**
 * Returns true when the locale exists in the site's locale list with status
 * `active`. A site without any explicit locale list is treated as
 * "everything allowed" so first-boot setups don't 404 every route.
 */
const isSiteLocaleActive = (
	site: { settings?: unknown } | null | undefined,
	locale: string,
): boolean => {
	const entries = readSiteLocaleEntries(site);
	if (entries.length === 0) return true;
	return entries.some(
		(entry) => entry.code === locale && (entry.status ?? "active") === "active",
	);
};

export type PhotonPublicRoutePageService = {
	resolvePage: (
		path: string,
		options: {
			locale?: string;
			publicRuntimeProjection: true;
			workspace?: null;
		},
	) => Promise<PublicRouteResolvablePage>;
};

export type PhotonPublicRoutePageContext = {
	contentLocale: string;
	currentPath: string;
	resolvedPath: string;
	resolvedPage: null | PublicPhotonResolvedPage;
	/**
	 * True when `resolvedPage` is the packaged "Page not found" document
	 * because the originally requested path resolved to nothing (or the
	 * locale is inactive). The render flow uses this to tag the response
	 * as 404 while still rendering the site shell.
	 */
	isNotFound?: boolean;
};

const tryResolveNotFoundPage = async (
	pageService: PhotonPublicRoutePageService,
	routeLocale: string,
): Promise<null | PublicPhotonResolvedPage> => {
	try {
		return await pageService
			.resolvePage(PHOTON_NOT_FOUND_ROUTE, {
				locale: routeLocale,
				publicRuntimeProjection: true,
				workspace: null,
			})
			.then(toPublicPhotonResolvedPage);
	} catch {
		// Backend may not know the synthetic path; treat as no fallback.
		return null;
	}
};

export const resolvePhotonPublicRoutePageContext = async ({
	path,
	routeLocale,
	pageService,
}: {
	path?: string[];
	routeLocale: string;
	pageService: PhotonPublicRoutePageService;
}): Promise<PhotonPublicRoutePageContext> => {
	const currentPath = buildPathnameFromSegments(path);
	const resolvedPage = await pageService
		.resolvePage(currentPath, {
			locale: routeLocale,
			publicRuntimeProjection: true,
			workspace: null,
		})
		.then(toPublicPhotonResolvedPage)
		.catch(() => null);

	if (resolvedPage) {
		return {
			contentLocale: routeLocale,
			currentPath,
			resolvedPath:
				resolvedPage.page.isDynamic === true
					? resolvedPage.page.route
					: (resolvedPage.page.navigationRoute ??
						resolvedPage.page.route ??
						currentPath),
			resolvedPage,
		};
	}

	const notFoundPage = await tryResolveNotFoundPage(pageService, routeLocale);

	return {
		contentLocale: routeLocale,
		currentPath,
		resolvedPath: currentPath,
		resolvedPage: notFoundPage,
		isNotFound: true,
	};
};

export type PhotonPublicRouteRenderContext<AuthState> =
	PhotonPublicRoutePageContext & {
		access: ReturnType<typeof resolvePhotonAccess>;
		authState: AuthState;
		isAuthenticated: boolean;
	};

export const resolvePhotonPublicRouteRenderContext = async <AuthState>({
	path,
	routeLocale,
	pageService,
	demoAccessAllowed,
	resolveAuthProviderData,
}: {
	path?: string[];
	routeLocale: string;
	pageService: PhotonPublicRoutePageService;
	demoAccessAllowed: boolean;
	resolveAuthProviderData: () => Promise<AuthState>;
}): Promise<PhotonPublicRouteRenderContext<AuthState>> => {
	const [authState, pageContext] = await Promise.all([
		resolveAuthProviderData(),
		resolvePhotonPublicRoutePageContext({
			path,
			routeLocale,
			pageService,
		}),
	]);
	const authStateLike = authState as AuthStateLike;
	const access = resolvePhotonAccess(authStateLike, {
		demoAccessAllowed,
	});

	return {
		...pageContext,
		access,
		authState,
		isAuthenticated: Boolean(authStateLike?.user),
	};
};

type PhotonPublicRenderableRouteContext<
	TContext extends { resolvedPage: unknown },
> = TContext & {
	resolvedPage: NonNullable<TContext["resolvedPage"]>;
};

export type PhotonPublicRouteAction<
	TContext extends { resolvedPage: unknown },
> =
	| {
			type: "redirect";
			href: string;
	  }
	| {
			type: "not-found";
	  }
	| {
			type: "render";
			context: PhotonPublicRenderableRouteContext<TContext>;
	  };

export const resolvePhotonPublicRouteAction = <
	TContext extends PhotonPublicRouteRenderContext<unknown>,
>({
	path,
	routeLocale,
	searchParams,
	context,
	routeConfig,
	accessGuards = [],
}: {
	path?: string[];
	routeLocale: string;
	searchParams: PhotonRouteSearchParams;
	context: TContext;
	routeConfig?: {
		adminPathPrefix?: string;
		queryKeys?: {
			mode?: string;
			profile?: string;
			branch?: string;
			revision?: string;
		};
	};
	accessGuards?: readonly PhotonAppPublicPageAccessGuard[];
}): PhotonPublicRouteAction<TContext> => {
	if (
		shouldRouteToPhotonAdminIntent(
			searchParams,
			context.access.canManage,
			path,
			routeConfig?.queryKeys,
			routeConfig?.adminPathPrefix,
		)
	) {
		return {
			type: "redirect",
			href: buildLocalizedRedirectHref({
				locale: routeLocale,
				prefix: routeConfig?.adminPathPrefix ?? "/photon-admin",
				path: buildPathnameFromSegments(path),
				searchParams,
			}),
		};
	}

	if (
		shouldChallengePhotonAdminIntent(
			searchParams,
			context.isAuthenticated,
			path,
			routeConfig?.queryKeys,
			routeConfig?.adminPathPrefix,
		)
	) {
		return {
			type: "redirect",
			href: buildLocalizedRedirectHref({
				locale: routeLocale,
				prefix: routeConfig?.adminPathPrefix ?? "/photon-admin",
				path: buildPathnameFromSegments(path),
				searchParams: stripAdminIntentSearchParams(
					searchParams,
					routeConfig?.queryKeys,
				),
			}),
		};
	}

	if (
		shouldStripUnauthorizedPhotonAdminIntent(
			searchParams,
			context.access.canManage,
			context.isAuthenticated,
			path,
			routeConfig?.queryKeys,
			routeConfig?.adminPathPrefix,
		)
	) {
		return {
			type: "redirect",
			href: buildLocalizedRedirectHref({
				locale: routeLocale,
				path: buildPathnameFromSegments(path),
				searchParams: stripAdminIntentSearchParams(
					searchParams,
					routeConfig?.queryKeys,
				),
			}),
		};
	}

	if (context.resolvedPage === null) {
		return {
			type: "not-found",
		};
	}

	// Active-locale guard: even if the backend returned a page, the public
	// site only serves locales whose admin status is `active`. Drafts and
	// inactives 404 for unauthenticated visitors. (Editors with admin
	// access reach draft locales via /photon-admin, which uses the editable-
	// locale list, not the public/active filter.) Render the not-found
	// document with the site shell rather than dropping into Next's 404.
	if (
		!isSiteLocaleActive(context.resolvedPage.site, routeLocale) &&
		!context.access.canManage
	) {
		return {
			type: "render",
			context: {
				...context,
				isNotFound: true,
			} as PhotonPublicRenderableRouteContext<TContext>,
		};
	}

	// Page resolver returned the synthesized not-found document. Render it
	// (the page service has already attached site shell) instead of
	// dropping into Next's not-found.tsx — the brand layout stays intact.
	if (context.isNotFound) {
		return {
			type: "render",
			context: context as PhotonPublicRenderableRouteContext<TContext>,
		};
	}

	if (context.resolvedPath !== context.currentPath) {
		return {
			type: "redirect",
			href: buildLocalizedRedirectHref({
				locale: routeLocale,
				path: context.resolvedPath,
				searchParams,
			}),
		};
	}

	for (const guard of accessGuards) {
		const result = guard({
			path,
			routeLocale,
			searchParams,
			context,
		});

		if (result?.type === "redirect") {
			return result;
		}
	}

	return {
		type: "render",
		context: context as PhotonPublicRenderableRouteContext<TContext>,
	};
};
