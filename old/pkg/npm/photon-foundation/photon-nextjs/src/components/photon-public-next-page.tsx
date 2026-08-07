"use client";

import {
	PhotonPublicPage as PhotonPublicRuntimePage,
	type PhotonPublicRuntimePageValue,
} from "@init/photon/public";
import type { PhotonApiTransport } from "../api/photon.service";
import type {
	PhotonI18nValue,
	PhotonInteractionActionDefinition,
	PhotonInteractionActionPresentation,
	PhotonInteractionGuardDefinition,
	PhotonInteractionGuardEvaluatorMap,
	PhotonLinkComponent,
	PhotonLinkFactory,
	PhotonInteractionSurfaceDefinition,
	PhotonInteractionSurfaceRendererMap,
	PhotonNavigateHandler,
	PhotonNavigationConfig,
	PhotonPrefetchHandler,
	PhotonRegistry,
	PhotonRouteContextField,
	PhotonSearchHandler,
	PhotonSearchResult,
	PhotonSiteFrameContributionRegistry,
	PhotonSiteFrameExtension,
	PhotonAccountTabExtension,
	PhotonAuthPageRenderer,
} from "@init/photon/server";
import type { PublicPhotonResolvedPage } from "../server/public-page-projection";

type PhotonAuthResourceState = {
	user?: unknown;
} | null;

type PhotonSearchApiClient = Pick<PhotonApiTransport, "get">;

export const withPhotonAuthResource = <
	TPage extends {
		resources: Record<string, unknown>;
	},
>(
	page: TPage,
	authState: PhotonAuthResourceState,
): TPage => ({
	...page,
	resources: {
		...page.resources,
		auth: {
			user: authState?.user ?? null,
		},
	},
});

export const toPhotonPublicRuntimePageValue = (
	page: PublicPhotonResolvedPage,
	authState: PhotonAuthResourceState,
): PhotonPublicRuntimePageValue =>
	withPhotonAuthResource(
		{
			document: page.document,
			page: page.page,
			pageSettings: page.pageSettings,
			runtimeData: page.runtimeData,
			site: page.site,
			resources: page.resources,
		},
		authState,
	);

export const createPhotonApiSearchHandler =
	({
		api,
		contentLocale,
		apiConfig,
	}: {
		api: PhotonSearchApiClient;
		contentLocale: string;
		apiConfig?: {
			photonPrefix?: string;
		};
	}): PhotonSearchHandler =>
	async ({ query, limit = 8 }) => {
		const response = await api.get(
			`${apiConfig?.photonPrefix ?? "/photon/v1"}/search`,
			{
				params: {
					query,
					limit,
				},
				headers: {
					"x-locale": contentLocale,
				},
			},
		);
		const responseData = response.data as { results?: unknown };

		return Array.isArray(responseData.results)
			? (responseData.results as PhotonSearchResult[])
			: [];
	};

export type PhotonPublicNextPageProps = {
	initialPage: PublicPhotonResolvedPage;
	authState: PhotonAuthResourceState;
	registry: PhotonRegistry;
	siteFrameExtensions?: PhotonSiteFrameExtension[];
	siteFrameContributionRegistry?: PhotonSiteFrameContributionRegistry;
	accountTabs?: PhotonAccountTabExtension[];
	interactionSurfaces?: PhotonInteractionSurfaceDefinition[];
	interactionActions?: PhotonInteractionActionDefinition[];
	interactionGuards?: PhotonInteractionGuardDefinition[];
	interactionGuardEvaluators?: PhotonInteractionGuardEvaluatorMap;
	interactionSurfaceRenderers?: PhotonInteractionSurfaceRendererMap;
	linkComponent: PhotonLinkComponent;
	linkFactory?: PhotonLinkFactory;
	navigate?: PhotonNavigateHandler;
	prefetch?: PhotonPrefetchHandler;
	renderAuthPage?: PhotonAuthPageRenderer;
	navigation?: PhotonNavigationConfig;
	requestAuth?: () => void;
	requestAuthAction?: PhotonInteractionActionPresentation;
	searchSite?: PhotonSearchHandler;
	i18n: PhotonI18nValue;
	routeContextFields?: PhotonRouteContextField[];
	routeContextValues?: Record<string, unknown>;
};

export const PhotonPublicNextPage = ({
	initialPage,
	authState,
	registry,
	siteFrameExtensions,
	siteFrameContributionRegistry,
	accountTabs,
	interactionSurfaces,
	interactionActions,
	interactionGuards,
	interactionGuardEvaluators,
	interactionSurfaceRenderers,
	linkComponent,
	linkFactory,
	navigate,
	prefetch,
	renderAuthPage,
	navigation,
	requestAuth,
	requestAuthAction,
	searchSite,
	i18n,
	routeContextFields,
	routeContextValues,
}: PhotonPublicNextPageProps) => (
	<PhotonPublicRuntimePage
		page={toPhotonPublicRuntimePageValue(initialPage, authState)}
		registry={registry}
		siteFrameExtensions={siteFrameExtensions}
			siteFrameContributionRegistry={siteFrameContributionRegistry}
			accountTabs={accountTabs}
			interactionSurfaces={interactionSurfaces}
			interactionActions={interactionActions}
			interactionGuards={interactionGuards}
			interactionGuardEvaluators={interactionGuardEvaluators}
			interactionSurfaceRenderers={interactionSurfaceRenderers}
		linkComponent={linkComponent}
		linkFactory={linkFactory}
		navigate={navigate}
		prefetch={prefetch}
		renderAuthPage={renderAuthPage}
		navigation={navigation}
		requestAuth={requestAuth}
		requestAuthAction={requestAuthAction}
		searchSite={searchSite}
		i18n={i18n}
		routeContextFields={routeContextFields}
		routeContextValues={routeContextValues}
	/>
);
