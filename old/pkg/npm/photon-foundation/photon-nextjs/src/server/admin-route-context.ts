import type { PhotonMode } from "@init/photon";
import { resolvePhotonMode } from "@init/photon/sdk";
import type {
	PhotonWorkspaceDashboard,
	PhotonWorkspaceSelection,
} from "../api/photon-workspace.models";
import type { PhotonWorkspaceService } from "../api/photon-workspace.service";
import { getWorkspaceSelectionFromSearchParamRecord } from "../helpers/workspace-query";
import { resolvePhotonAdminAuthAccess } from "./admin-auth-access";
import { resolveAdminWorkspaceDashboard } from "./admin-workspace-dashboard";
import {
	buildLocalizedRedirectHref,
	buildPathnameFromSegments,
	type PhotonRouteSearchParams,
} from "./route-url";
import {
	stripAdminIntentSearchParams,
	stripWorkspaceSelectionSearchParams,
} from "./admin-intent-policy";

export type PhotonRouteRequestContext<TResolvedPage = unknown> = {
	routeLocale?: string;
	contentLocale: string;
	currentPath: string;
	resolvedPath: string;
	resolvedPage: TResolvedPage;
};

export type PhotonRequestContextResolver<TResolvedPage = unknown> = (input: {
	path?: string[];
	routeLocale: string;
	workspace?: Partial<PhotonWorkspaceSelection> | null;
	/** A2 preview lens — `?photonRelease=<id>` (backend-gated on manage-auth). */
	releaseId?: string | null;
}) => Promise<PhotonRouteRequestContext<TResolvedPage>>;

export const buildLocalizedPhotonAdminRedirectHref = ({
	locale,
	path,
	searchParams,
	adminPathPrefix = "/photon-admin",
}: {
	locale: string;
	path: string;
	searchParams: PhotonRouteSearchParams;
	adminPathPrefix?: string;
}) =>
	buildLocalizedRedirectHref({
		locale,
		prefix: adminPathPrefix,
		path,
		searchParams,
	});

export const normalizePhotonWorkspaceSelection = (
	selection:
		| null
		| undefined
		| Partial<{
				profileId: string;
				branch: string;
				revisionId?: null | string;
		  }>,
): null | PhotonWorkspaceSelection =>
	selection?.profileId
		? {
				profileId: selection.profileId,
				branch: selection.branch ?? "main",
				revisionId: selection.revisionId ?? null,
			}
		: null;

type ResolvePhotonAdminRouteContextInput<AuthState, TResolvedPage> = {
	path?: string[];
	routeLocale: string;
	searchParams: PhotonRouteSearchParams;
	routeConfig?: {
		adminPathPrefix?: string;
		queryKeys?: {
			mode?: string;
			profile?: string;
			branch?: string;
			revision?: string;
		};
	};
	demoAccessAllowed: boolean;
	resolveAuthProviderData: () => Promise<AuthState>;
	resolveRequestContext: PhotonRequestContextResolver<TResolvedPage>;
	workspaceService: Pick<PhotonWorkspaceService, "resolveDashboard">;
};

export type PhotonAdminRouteContext<AuthState, TResolvedPage = unknown> =
	PhotonRouteRequestContext<TResolvedPage> & {
		access: Awaited<
			ReturnType<typeof resolvePhotonAdminAuthAccess<AuthState>>
		>["access"];
		authState: AuthState;
		isAuthenticated: boolean;
		requestedMode: PhotonMode;
		hasExplicitRequestedWorkspaceSelection: boolean;
		initialWorkspaceDashboard: null | PhotonWorkspaceDashboard;
		resolvedWorkspaceSelection: null | PhotonWorkspaceSelection;
	};

export const resolvePhotonAdminRouteContext = async <
	AuthState,
	TResolvedPage = unknown,
>({
	path,
	routeLocale,
	searchParams,
	routeConfig,
	demoAccessAllowed,
	resolveAuthProviderData,
	resolveRequestContext,
	workspaceService,
}: ResolvePhotonAdminRouteContextInput<AuthState, TResolvedPage>): Promise<
	PhotonAdminRouteContext<AuthState, TResolvedPage | null>
> => {
	const { access, authState, isAuthenticated } =
		await resolvePhotonAdminAuthAccess({
			demoAccessAllowed,
			resolveAuthProviderData,
		});

	if (!access.canManage) {
		return {
			access,
			authState,
			isAuthenticated,
			resolvedPage: null,
			currentPath: buildPathnameFromSegments(path),
			resolvedPath: "/",
			contentLocale: routeLocale,
			requestedMode: "preview",
			hasExplicitRequestedWorkspaceSelection: false,
			initialWorkspaceDashboard: null,
			resolvedWorkspaceSelection: null,
		};
	}

	const requestedMode = resolvePhotonMode(
		searchParams[routeConfig?.queryKeys?.mode ?? "mode"],
		access.canManage,
	);
	const requestedWorkspaceSelection =
		getWorkspaceSelectionFromSearchParamRecord(
			searchParams,
			routeConfig?.queryKeys,
		);
	const hasExplicitRequestedWorkspaceSelection = Boolean(
		requestedWorkspaceSelection.profileId,
	);
	const initialWorkspaceDashboard = access.isDemoAccess
		? null
		: await resolveAdminWorkspaceDashboard({
				selection: requestedWorkspaceSelection,
				service: workspaceService,
			});
	const resolvedWorkspaceSelection = normalizePhotonWorkspaceSelection(
		initialWorkspaceDashboard?.workspace?.ref ?? null,
	);
	// A2 whole-site preview lens — `?photonRelease=<id>`. Threaded unconditionally;
	// the backend HARD-GATES it on manage-auth, so an unauthorized viewer never
	// receives release content (no leakage from threading it here).
	const requestedReleaseValue = searchParams.photonRelease;
	const requestedReleaseId =
		typeof requestedReleaseValue === "string"
			? requestedReleaseValue
			: Array.isArray(requestedReleaseValue)
				? requestedReleaseValue[0]
				: undefined;

	const resolvedContext = await resolveRequestContext({
		path,
		routeLocale,
		workspace: resolvedWorkspaceSelection,
		releaseId: requestedReleaseId,
	});

	return {
		...resolvedContext,
		access,
		authState,
		isAuthenticated,
		requestedMode,
		hasExplicitRequestedWorkspaceSelection,
		initialWorkspaceDashboard,
		resolvedWorkspaceSelection,
	};
};

export const shouldUsePhotonAdminMetadataFallback = (
	searchParams: PhotonRouteSearchParams,
	routeConfig?: {
		queryKeys?: {
			mode?: string;
			profile?: string;
			branch?: string;
			revision?: string;
		};
	},
) =>
	Boolean(
		searchParams[routeConfig?.queryKeys?.mode ?? "mode"] ||
			searchParams[routeConfig?.queryKeys?.profile ?? "photonProfile"] ||
			searchParams[routeConfig?.queryKeys?.branch ?? "photonBranch"] ||
			searchParams[routeConfig?.queryKeys?.revision ?? "photonRevision"],
	);

type PhotonAdminRenderableRouteContext<
	TContext extends { resolvedPage: unknown },
> = TContext & {
	resolvedPage: NonNullable<TContext["resolvedPage"]>;
};

export type PhotonAdminRouteAction<
	TContext extends { resolvedPage: unknown },
> =
	| {
			type: "login-required";
			redirectTo: string;
			context: TContext;
	  }
	| {
			type: "access-denied";
			context: TContext;
	  }
	| {
			type: "redirect";
			href: string;
	  }
	| {
			type: "not-found";
	  }
	| {
			type: "render";
			context: PhotonAdminRenderableRouteContext<TContext>;
	  };

export const resolvePhotonAdminRouteAction = <
	TContext extends PhotonAdminRouteContext<unknown, unknown>,
>({
	context,
	routeLocale,
	searchParams,
	routeConfig,
}: {
	context: TContext;
	routeLocale: string;
	searchParams: PhotonRouteSearchParams;
	routeConfig?: {
		adminPathPrefix?: string;
		queryKeys?: {
			mode?: string;
			profile?: string;
			branch?: string;
			revision?: string;
		};
	};
}): PhotonAdminRouteAction<TContext> => {
	if (!context.access.canManage) {
		if (context.isAuthenticated) {
			return {
				type: "access-denied",
				context,
			};
		}

		return {
			type: "login-required",
			redirectTo: buildLocalizedPhotonAdminRedirectHref({
				locale: routeLocale,
				path: context.currentPath,
				searchParams: stripAdminIntentSearchParams(
					searchParams,
					routeConfig?.queryKeys,
				),
				adminPathPrefix: routeConfig?.adminPathPrefix,
			}),
			context,
		};
	}

	if (
		context.hasExplicitRequestedWorkspaceSelection &&
		context.resolvedWorkspaceSelection === null
	) {
		return {
			type: "redirect",
			href: buildLocalizedPhotonAdminRedirectHref({
				locale: routeLocale,
				path: context.resolvedPath,
				searchParams: stripWorkspaceSelectionSearchParams(
					searchParams,
					routeConfig?.queryKeys,
				),
				adminPathPrefix: routeConfig?.adminPathPrefix,
			}),
		};
	}

	if (context.resolvedPage === null) {
		return {
			type: "not-found",
		};
	}

	if (context.resolvedPath !== context.currentPath) {
		return {
			type: "redirect",
			href: buildLocalizedPhotonAdminRedirectHref({
				locale: routeLocale,
				path: context.resolvedPath,
				searchParams,
				adminPathPrefix: routeConfig?.adminPathPrefix,
			}),
		};
	}

	return {
		type: "render",
		context: context as PhotonAdminRenderableRouteContext<TContext>,
	};
};
