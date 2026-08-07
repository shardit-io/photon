import type { Metadata } from "next";
import { headers } from "next/headers";
import { notFound, redirect } from "next/navigation";
import { getLocale } from "next-intl/server";
import { cache } from "react";
import type { ReactNode } from "react";
import { parsePhotonStudioUiStateCookie } from "@init/photon/server";
import type { PhotonApp } from "../app";
import type {
	PhotonAppPublicPageAccessGuard,
	PhotonAppServiceMap,
} from "../app-config";
import { toPhotonNavigationConfig } from "../app-config";
import type {
	PhotonApiTransport,
	PhotonRequestLocaleSetter,
} from "../api/photon.service";
import { createPhotonPageService } from "../api/photon.service";
import {
	createPhotonWorkspaceService,
	type PhotonWorkspaceService,
} from "../api/photon-workspace.service";
import type {
	PhotonPageDecorator,
	PhotonSearchProvider,
} from "./app-page-service";
import { createPhotonAppPageService } from "./app-page-service";
import { shouldShowPhotonAdminMetadata } from "./admin-intent-policy";
import {
	resolvePhotonAdminAuthAccess,
	type PhotonAdminAuthAccessResult,
} from "./admin-auth-access";
import {
	resolvePhotonAdminRouteAction,
	resolvePhotonAdminRouteContext,
	shouldUsePhotonAdminMetadataFallback,
	type PhotonRequestContextResolver,
} from "./admin-route-context";
import { buildPhotonPageMetadata } from "./build-photon-page-metadata";
import { createPhotonRequestContextResolver } from "./photon-request-context";
import { buildPublicPhotonPageMetadata } from "./public-page-projection";
import { getPhotonStudioPreferenceScopeKey } from "../constants";
import { resolvePhotonSdkInterfaceLocale } from "../helpers/page-helpers";
import {
	resolvePhotonPublicRouteAction,
	resolvePhotonPublicRoutePageContext,
	resolvePhotonPublicRouteRenderContext,
	type PhotonPublicRoutePageService,
} from "./public-route-context";
import {
	buildLocalizedRedirectHref,
	deserializePathPayload,
	deserializeSearchParamsPayload,
	serializeSearchParamsPayload,
	toUrlSearchParams,
} from "./route-url";

type PhotonRouteSearchParams = Record<string, string | string[] | undefined>;

type PhotonServerPublicRoute = {
	match: (input: {
		path?: string[];
		routeLocale: string;
		searchParams: PhotonRouteSearchParams;
	}) => boolean;
	render: (input: {
		path?: string[];
		routeLocale: string;
		searchParams: PhotonRouteSearchParams;
	}) => ReactNode | Promise<ReactNode>;
	metadata?: (input: {
		path?: string[];
		routeLocale: string;
		searchParams: PhotonRouteSearchParams;
	}) => Metadata | Promise<Metadata>;
};

type PhotonServerAuthPublicRoutes = {
	resolve: (path?: string[]) => string | null;
	render: (
		route: string,
		searchParams: PhotonRouteSearchParams,
	) => ReactNode | Promise<ReactNode>;
	getTitle: (route: string) => string;
};

export type PhotonServerAppOptions = {
	api?: PhotonApiTransport;
	setRequestLocale?: PhotonRequestLocaleSetter;
	locale?: {
		setRequestLocale?: PhotonRequestLocaleSetter;
	};
	services?: PhotonAppServiceMap;
	resolveAuthProviderData?: () => Promise<any>;
	auth?: {
		resolveSession?: () => Promise<any>;
		demoAccessAllowed?: boolean;
		toAdminInitialAuthState?: (authState: unknown) => unknown;
		toPublicInitialAuthState?: (authState: unknown) => unknown;
		publicRoutes?: PhotonServerAuthPublicRoutes;
	};
	pageDecorators?: readonly PhotonPageDecorator[];
	searchProviders?: readonly PhotonSearchProvider[];
	publicPageAccessGuards?: readonly PhotonAppPublicPageAccessGuard[];
	modules?: readonly PhotonServerModule[];
	supportedRouteLocales?: readonly string[];
};

export type PhotonServerModule = {
	name?: string;
	setup?: (input: {
		app: PhotonApp;
		services: PhotonAppServiceMap;
		api?: PhotonApiTransport;
		setRequestLocale?: PhotonRequestLocaleSetter;
	}) => void;
	pageDecorators?: readonly PhotonPageDecorator[];
	searchProviders?: readonly PhotonSearchProvider[];
	publicRoutes?: readonly PhotonServerPublicRoute[];
	publicPageAccessGuards?: readonly PhotonAppPublicPageAccessGuard[];
};

export const createPhotonServerModule = <TModule extends PhotonServerModule>(
	module: TModule,
) => module;

type PhotonServerModuleBinding = {
	module: PhotonServerModule;
	services: PhotonAppServiceMap;
};

type PhotonAdminPageRouteProps = {
	initialPage: unknown;
	initialAuthState: unknown;
	initialWorkspaceDashboard: unknown;
	initialRequestedSelection: unknown;
	initialSearchSnapshot: string;
	initialStudioUiState?: unknown;
	initialMode: "preview" | "content" | "builder";
	currentPath: string;
	routeLocale: string;
	contentLocale: string;
	initialInterfaceMessages?: Record<string, unknown>;
};

type PhotonPublicPageRouteProps = {
	initialPage: unknown;
	initialAuthState: unknown;
	currentPath: string;
	routeLocale: string;
	contentLocale: string;
	initialInterfaceMessages?: Record<string, unknown>;
};

type PhotonRouteParams = Promise<{ locale: string; path?: string[] }>;
type PhotonRouteSearchParamsPromise = Promise<PhotonRouteSearchParams>;

const missingBoundServiceError = (label: string) =>
	new Error(`Photon server app is missing bound ${label}.`);

const resolveRequiredValue = <T,>(value: T | undefined, label: string): T => {
	if (value === undefined) {
		throw missingBoundServiceError(label);
	}

	return value;
};

const resolveModuleServices = (
	appServices: PhotonAppServiceMap,
	moduleServices: Record<string, unknown | "inherit"> | undefined,
	bindServices: PhotonAppServiceMap,
): PhotonAppServiceMap => {
	const resolved: PhotonAppServiceMap = {
		...appServices,
	};

	for (const [key, value] of Object.entries(moduleServices ?? {})) {
		if (value !== "inherit") {
			resolved[key] = value;
		}
	}

	return {
		...resolved,
		...bindServices,
	};
};

const findStaticAppModule = (app: PhotonApp, moduleName?: string) =>
	moduleName
		? app.config.modules.find((module) => module.name === moduleName)
		: undefined;

export const createPhotonServerApp = (
	app: PhotonApp,
	options: PhotonServerAppOptions = {},
) => {
	const resolvedSetRequestLocale =
		options.locale?.setRequestLocale ?? options.setRequestLocale;
	const bindServices: PhotonAppServiceMap = {
		...(options.services ?? {}),
		...(options.api ? { http: options.api } : {}),
	};
	const resolvedApi =
		options.api ??
		(options.services?.http as PhotonApiTransport | undefined) ??
		(app.config.services.http as PhotonApiTransport | undefined);
	const appModuleBindings: PhotonServerModuleBinding[] = (
		app.config.modules ?? []
	)
		.flatMap((module) =>
			module.server
				? [
						{
							module: createPhotonServerModule({
								name: module.name,
								...module.server,
							} as PhotonServerModule),
							services: resolveModuleServices(
								app.config.services,
								module.services,
								bindServices,
							),
						},
					]
				: [],
		);
	const legacyModuleBindings: PhotonServerModuleBinding[] = [
		...(options.modules ?? []),
	].map((module) => ({
		module,
		services: resolveModuleServices(
			app.config.services,
			findStaticAppModule(app, module.name)?.services,
			bindServices,
		),
	}));
	const modules = [...appModuleBindings, ...legacyModuleBindings];
	const navigation = toPhotonNavigationConfig(app.config);
	const pageDecorators: PhotonPageDecorator[] = [
		...modules.flatMap((binding) =>
			(binding.module.pageDecorators ?? []).map(
				(decorator) =>
					((path: string, page: unknown) =>
						decorator(path, page as never, {
							services: binding.services,
						})) as PhotonPageDecorator,
			),
		),
		...(options.pageDecorators ?? []),
	];
	const searchProviders: PhotonSearchProvider[] = [
		...modules.flatMap((binding) =>
			(binding.module.searchProviders ?? []).map(
				(provider) =>
					((query: string, limit: number, input?: Record<string, unknown>) =>
						provider(query, limit, {
							...(input ?? {}),
							services: binding.services,
						})) as PhotonSearchProvider,
			),
		),
		...(options.searchProviders ?? []),
	];
	const publicRoutes = modules.flatMap(
		(binding) => binding.module.publicRoutes ?? [],
	);
	const publicPageAccessGuards = [
		...modules.flatMap(
			(binding) => binding.module.publicPageAccessGuards ?? [],
		),
		...(options.publicPageAccessGuards ?? []),
	];

	for (const binding of modules) {
		binding.module.setup?.({
			app,
			services: binding.services,
			api: binding.services.http as PhotonApiTransport | undefined,
			setRequestLocale: resolvedSetRequestLocale,
		});
	}

	const createBoundPageService = (transport: PhotonApiTransport) =>
		createPhotonAppPageService(createPhotonPageService(transport, app.config.api), {
			pageDecorators,
			searchProviders,
			packagedDocuments: app.packagedDocuments,
		});

	const pageService = resolvedApi
		? createBoundPageService(resolvedApi)
		: undefined;
	const workspaceService = resolvedApi
		? createPhotonWorkspaceService(resolvedApi, app.config.api)
		: undefined;
	const resolveRequestContext =
		pageService && resolvedSetRequestLocale
			? createPhotonRequestContextResolver({
					pageService,
					setRequestLocale: resolvedSetRequestLocale,
				})
			: undefined;
	const resolveBoundAuthProviderData = () =>
		options.resolveAuthProviderData ??
		options.auth?.resolveSession ??
		undefined;
	const isPhotonDemoAccessAllowed =
		options.auth?.demoAccessAllowed ??
		(process.env.NEXT_PUBLIC_PHOTON_DEMO_ACCESS === "true");
	const supportedRouteLocales = new Set(
		options.supportedRouteLocales ?? app.config.i18n.routeLocales,
	);
	const supportedInterfaceLocales = app.config.i18n.interfaceLocales.map(
		(locale) => locale.code,
	);
	const assertSupportedRouteLocale = (locale: string) => {
		if (!supportedRouteLocales.has(locale)) {
			notFound();
		}
	};
	const resolveInitialInterfaceLocale = (routeLocale: string) =>
		resolvePhotonSdkInterfaceLocale(
			null,
			routeLocale,
			supportedInterfaceLocales,
		) ?? app.config.i18n.defaultInterfaceLocale;
	const resolveInitialInterfaceMessages = async (routeLocale: string) => {
		const interfaceLocale = resolveInitialInterfaceLocale(routeLocale);
		const staticMessages = app.config.i18n.messages[interfaceLocale];

		if (staticMessages) {
			return staticMessages;
		}

		if (interfaceLocale === routeLocale) {
			try {
				const { getMessages } = (await import("next-intl/server")) as {
					getMessages?: (input?: {
						locale?: string;
					}) => Promise<Record<string, unknown>>;
				};

				return typeof getMessages === "function"
					? await getMessages()
					: undefined;
			} catch {
				return undefined;
			}
		}

		if (!app.config.i18n.messagesLoader) {
			return undefined;
		}

		try {
			return await app.config.i18n.messagesLoader(interfaceLocale);
		} catch {
			return undefined;
		}
	};
	const resolveMatchedPublicRoute = (input: {
		path?: string[];
		routeLocale: string;
		searchParams: PhotonRouteSearchParams;
	}) =>
		publicRoutes.find((route) => route.match(input));

	const createAdminRouteHandlers = <
		TInitialAuthState,
		TPageProps extends PhotonAdminPageRouteProps,
	>({
		toInitialAuthState = (
			options.auth?.toAdminInitialAuthState ??
			((authState: unknown) => authState)
		) as (authState: unknown) => TInitialAuthState,
		renderPage,
		renderAccessDenied,
	}: {
		toInitialAuthState?: (authState: unknown) => TInitialAuthState;
		renderPage: (props: TPageProps) => ReactNode;
		renderAccessDenied: (input: { locale: string }) => ReactNode;
	}) => {
		const resolveAuthProviderData = resolveRequiredValue(
			resolveBoundAuthProviderData(),
			"auth provider resolver",
		);
		const resolvePhotonPageRenderContext = cache(
			async (
				pathPayload: string,
				routeLocale: string,
				searchParamsPayload: string,
			) => {
				const routeContext = await resolvePhotonAdminRouteContext({
					path: deserializePathPayload(pathPayload),
					routeLocale,
					searchParams: deserializeSearchParamsPayload(searchParamsPayload),
					demoAccessAllowed: isPhotonDemoAccessAllowed,
					resolveAuthProviderData,
					resolveRequestContext:
						resolveRequiredValue(
							resolveRequestContext,
							"request context resolver",
						) as PhotonRequestContextResolver<any>,
					workspaceService: resolveRequiredValue(
						workspaceService,
						"workspace service",
					),
					routeConfig: app.config.routes,
				});

				return {
					...routeContext,
					initialAuthState: toInitialAuthState(routeContext.authState),
				};
			},
		);

		return {
			generateMetadata: async ({
				params,
				searchParams,
			}: {
				params: PhotonRouteParams;
				searchParams: PhotonRouteSearchParamsPromise;
			}): Promise<Metadata> => {
				const [routeLocale, routeParams, resolvedSearchParams] = await Promise.all([
					getLocale(),
					params,
					searchParams,
				]);
				assertSupportedRouteLocale(routeParams.locale);
				const { path } = routeParams;

				if (shouldUsePhotonAdminMetadataFallback(resolvedSearchParams, app.config.routes)) {
					return { title: "Photon" };
				}

				const { access } = (await resolvePhotonAdminAuthAccess({
					demoAccessAllowed: isPhotonDemoAccessAllowed,
					resolveAuthProviderData,
				})) as PhotonAdminAuthAccessResult<unknown>;

				if (!access.canManage) {
					return { title: "Photon" };
				}

				const { resolvedPath, resolvedPage } = await resolveRequiredValue(
					resolveRequestContext,
					"request context resolver",
				)({
					path,
					routeLocale,
					workspace: null,
				});

				return buildPhotonPageMetadata(resolvedPath, resolvedPage, routeLocale);
			},
			render: async ({
				params,
				searchParams,
			}: {
				params: PhotonRouteParams;
				searchParams: PhotonRouteSearchParamsPromise;
			}) => {
				const [routeLocale, routeParams, resolvedSearchParams] = await Promise.all([
					getLocale(),
					params,
					searchParams,
				]);
				assertSupportedRouteLocale(routeParams.locale);
				const { path } = routeParams;
				const context = await resolvePhotonPageRenderContext(
					JSON.stringify(path ?? null),
					routeLocale,
					serializeSearchParamsPayload(resolvedSearchParams),
				);
				const action = resolvePhotonAdminRouteAction({
					context,
					routeLocale,
					searchParams: resolvedSearchParams,
					routeConfig: app.config.routes,
				});

				if (action.type === "access-denied") {
					return renderAccessDenied({ locale: routeLocale });
				}

				if (action.type === "login-required") {
					redirect(
						buildLocalizedRedirectHref({
							locale: routeLocale,
							path: "/login",
							searchParams: { redirectTo: action.redirectTo },
						}),
					);
				}

				if (action.type === "redirect") {
					redirect(action.href);
				}

				if (action.type === "not-found") {
					notFound();
				}

				const {
					requestedMode,
					hasExplicitRequestedWorkspaceSelection,
					initialWorkspaceDashboard,
					resolvedWorkspaceSelection,
					contentLocale,
					currentPath,
					resolvedPage: initialPage,
					initialAuthState,
				} = action.context;
				const initialInterfaceMessages =
					await resolveInitialInterfaceMessages(routeLocale);
				const initialStudioUiState = parsePhotonStudioUiStateCookie({
					cookieHeader: (await headers()).get("cookie"),
					scopeKey: getPhotonStudioPreferenceScopeKey(
						currentPath,
						contentLocale,
						resolvedWorkspaceSelection,
					),
				});

				return renderPage({
					initialPage,
					initialAuthState,
					initialWorkspaceDashboard,
					initialRequestedSelection:
						hasExplicitRequestedWorkspaceSelection
							? resolvedWorkspaceSelection
							: null,
					initialSearchSnapshot: toUrlSearchParams(resolvedSearchParams).toString(),
					initialStudioUiState,
					initialMode: requestedMode,
					currentPath,
					routeLocale,
					contentLocale,
					initialInterfaceMessages,
				} as TPageProps);
			},
		};
	};

	const createPublicRouteHandlers = <
		TInitialAuthState,
		TPageProps extends PhotonPublicPageRouteProps,
	>({
		toInitialAuthState = (
			options.auth?.toPublicInitialAuthState ??
			((authState: unknown) => authState)
		) as (authState: unknown) => TInitialAuthState,
		renderPage,
	}: {
		toInitialAuthState?: (authState: unknown) => TInitialAuthState;
		renderPage: (props: TPageProps) => ReactNode;
	}) => {
		const resolveAuthProviderData = resolveRequiredValue(
			resolveBoundAuthProviderData(),
			"auth provider resolver",
		);
		const resolvePhotonPublicPageContext = cache(
			async (pathPayload: string, routeLocale: string) =>
				resolvePhotonPublicRoutePageContext({
					path: deserializePathPayload(pathPayload),
					routeLocale,
					pageService: resolveRequiredValue(pageService, "page service"),
				}),
		);
		const resolvePhotonPageRenderContext = cache(
			async (pathPayload: string, routeLocale: string, _searchParamsPayload: string) => {
				const routeContext = await resolvePhotonPublicRouteRenderContext({
					path: deserializePathPayload(pathPayload),
					routeLocale,
					demoAccessAllowed: isPhotonDemoAccessAllowed,
					resolveAuthProviderData,
					pageService: resolveRequiredValue(pageService, "page service"),
				});

				return {
					...routeContext,
					publicAuthState: toInitialAuthState(routeContext.authState),
				};
			},
		);

		return {
			generateMetadata: async ({
				params,
				searchParams,
			}: {
				params: PhotonRouteParams;
				searchParams: PhotonRouteSearchParamsPromise;
			}): Promise<Metadata> => {
				const [routeLocale, routeParams, resolvedSearchParams] = await Promise.all([
					getLocale(),
					params,
					searchParams,
				]);
				assertSupportedRouteLocale(routeParams.locale);
				const { path } = routeParams;
				const matchedRoute = resolveMatchedPublicRoute({
					path,
					routeLocale,
					searchParams: resolvedSearchParams,
				});
				const authPublicRoutes = options.auth?.publicRoutes;
				const authRoute = authPublicRoutes?.resolve(path);

				if (matchedRoute?.metadata) {
					return await matchedRoute.metadata({
						path,
						routeLocale,
						searchParams: resolvedSearchParams,
					});
				}

				if (authRoute) {
					return {
						title: `${options.auth?.publicRoutes?.getTitle(authRoute)} | Photon`,
					};
				}

				if (shouldShowPhotonAdminMetadata(resolvedSearchParams, app.config.routes.queryKeys)) {
					return { title: "Photon" };
				}

				const { resolvedPath, resolvedPage } = await resolvePhotonPublicPageContext(
					JSON.stringify(path ?? null),
					routeLocale,
				);

				return buildPublicPhotonPageMetadata(
					resolvedPath,
					resolvedPage,
					routeLocale,
				);
			},
			render: async ({
				params,
				searchParams,
			}: {
				params: PhotonRouteParams;
				searchParams: PhotonRouteSearchParamsPromise;
			}) => {
				const [routeLocale, routeParams, resolvedSearchParams] = await Promise.all([
					getLocale(),
					params,
					searchParams,
				]);
				assertSupportedRouteLocale(routeParams.locale);
				const { path } = routeParams;
				const matchedRoute = resolveMatchedPublicRoute({
					path,
					routeLocale,
					searchParams: resolvedSearchParams,
				});
				const authPublicRoutes = options.auth?.publicRoutes;
				const authRoute = authPublicRoutes?.resolve(path);

				if (matchedRoute) {
					return await matchedRoute.render({
						path,
						routeLocale,
						searchParams: resolvedSearchParams,
					});
				}

				if (authRoute && authPublicRoutes) {
					return await authPublicRoutes.render(authRoute, resolvedSearchParams);
				}

				const context = await resolvePhotonPageRenderContext(
					JSON.stringify(path ?? null),
					routeLocale,
					serializeSearchParamsPayload(resolvedSearchParams),
				);
				const action = resolvePhotonPublicRouteAction({
					path,
					routeLocale,
					searchParams: resolvedSearchParams,
					context,
					routeConfig: app.config.routes,
					accessGuards: publicPageAccessGuards,
				});

				if (action.type === "redirect") {
					redirect(action.href);
				}

				if (action.type === "not-found") {
					notFound();
				}

				const {
					publicAuthState,
					contentLocale,
					currentPath,
					resolvedPage: initialPage,
				} = action.context;
				const initialInterfaceMessages =
					await resolveInitialInterfaceMessages(routeLocale);

				return renderPage({
					initialPage,
					initialAuthState: publicAuthState,
					currentPath,
					routeLocale,
					contentLocale,
					initialInterfaceMessages,
				} as TPageProps);
			},
		};
	};

	return {
		app,
		config: app.config,
		navigation,
		packagedDocuments: app.packagedDocuments,
		profileSources: app.profileSources,
		createProfileTree: app.createProfileTree,
		supportedRouteLocales: [...supportedRouteLocales],
		setRequestLocale: resolvedSetRequestLocale,
		pageService,
		workspaceService,
		resolveRequestContext,
		buildPageMetadata: buildPhotonPageMetadata,
		createPageService: (transport?: PhotonApiTransport) =>
			createBoundPageService(
				transport ?? resolveRequiredValue(resolvedApi, "api transport"),
			),
		createWorkspaceService: (transport?: PhotonApiTransport) =>
			createPhotonWorkspaceService(
				transport ?? resolveRequiredValue(resolvedApi, "api transport"),
				app.config.api,
			),
		resolvePhotonAdminRouteContext: <AuthState, TResolvedPage = unknown>(input: {
			path?: string[];
			routeLocale: string;
			searchParams: PhotonRouteSearchParams;
			demoAccessAllowed: boolean;
			resolveAuthProviderData: () => Promise<AuthState>;
			resolveRequestContext?: PhotonRequestContextResolver<TResolvedPage>;
			workspaceService?: Pick<PhotonWorkspaceService, "resolveDashboard">;
		}) =>
			resolvePhotonAdminRouteContext({
				...input,
				resolveRequestContext:
					input.resolveRequestContext ??
					(resolveRequiredValue(
						resolveRequestContext,
						"request context resolver",
					) as PhotonRequestContextResolver<any>),
				workspaceService:
					input.workspaceService ??
					resolveRequiredValue(workspaceService, "workspace service"),
				routeConfig: app.config.routes,
			}),
		resolvePhotonAdminRouteAction: (input: {
			context: any;
			routeLocale: string;
			searchParams: PhotonRouteSearchParams;
		}) =>
			resolvePhotonAdminRouteAction({
				...input,
				routeConfig: app.config.routes,
			}),
		resolvePhotonPublicRoutePageContext: (input: {
			path?: string[];
			routeLocale: string;
			pageService?: PhotonPublicRoutePageService;
		}) =>
			resolvePhotonPublicRoutePageContext({
				...input,
				pageService:
					input.pageService ?? resolveRequiredValue(pageService, "page service"),
			}),
		resolvePhotonPublicRouteRenderContext: <AuthState>(input: {
			path?: string[];
			routeLocale: string;
			pageService?: PhotonPublicRoutePageService;
			demoAccessAllowed: boolean;
			resolveAuthProviderData: () => Promise<AuthState>;
		}) =>
			resolvePhotonPublicRouteRenderContext({
				...input,
				pageService:
					input.pageService ?? resolveRequiredValue(pageService, "page service"),
			}),
		resolvePhotonPublicRouteAction: (input: {
			path?: string[];
			routeLocale: string;
			searchParams: PhotonRouteSearchParams;
			context: any;
		}) =>
			resolvePhotonPublicRouteAction({
				...input,
				routeConfig: app.config.routes,
			}),
		shouldUsePhotonAdminMetadataFallback: (
			searchParams: PhotonRouteSearchParams,
		) => shouldUsePhotonAdminMetadataFallback(searchParams, app.config.routes),
		shouldShowPhotonAdminMetadata: (
			searchParams: PhotonRouteSearchParams,
		) => shouldShowPhotonAdminMetadata(searchParams, app.config.routes.queryKeys),
		createAdminRoute: createAdminRouteHandlers,
		createPublicRoute: createPublicRouteHandlers,
		createAdminRouteHandlers,
		createPublicRouteHandlers,
	};
};

export type PhotonServerApp = ReturnType<typeof createPhotonServerApp>;
