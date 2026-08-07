"use client";

import {
	createPhotonRuntime as createPhotonAdminRuntime,
	photonSystemKit,
	type PhotonI18nValue,
	type PhotonInteractionActionPresentation,
	type PhotonInteractionSurfaceRendererMap,
	type PhotonInteractionSurfaceRendererProps,
	type PhotonRegistryEntry,
	type PhotonVersionedStateDefinition,
} from "@init/photon";
import {
	createPhotonRuntime,
	photonSystemKit as photonPublicSystemKit,
	resolveRouteContext,
} from "@init/photon/public";
import type { ComponentType, ReactNode } from "react";
import { useCallback, useEffect, useMemo, useState } from "react";
import { usePathname, useSearchParams } from "next/navigation";
import { resolvePhotonAccess } from "@init/photon/sdk";
import type { PhotonApp } from "./app";
import type {
	PhotonAppAuthDialogConfig,
	PhotonAppServiceMap,
} from "./app-config";
import { toPhotonNavigationConfig } from "./app-config";
import {
	createPhotonPageService,
	type PhotonApiTransport,
	type PhotonRequestLocaleSetter,
} from "./api/photon.service";
import { createPhotonWorkspaceService } from "./api/photon-workspace.service";
import { setPhotonDemoSeedSurfaces } from "./demo-workspace/runtime";
import {
	createPhotonClientRuntimePageService,
	type PhotonRuntimePageDecorator,
} from "./components/runtime-page-service";
import {
	createPhotonApiSearchHandler,
	PhotonPublicNextPage,
	withPhotonAuthResource,
} from "./components/photon-public-next-page";
import {
	createPhotonNextLinkComponent,
	resolvePhotonNextHref,
} from "./components/photon-next-link";
import { PhotonNextjsPage } from "./components/photon-page";
import {
	usePhotonPublicAdminShortcut,
	type PhotonPublicAdminShortcutInput,
} from "./components/public-admin-shortcut";
import {
	primePhotonSdkMessages,
	readPhotonSdkMessage,
	resolvePhotonSdkInterfaceLocale,
	resolvePhotonSdkMessages,
	shouldLoadPhotonSdkMessages,
	type PhotonSdkInterfaceLocale,
} from "./helpers/page-helpers";
import { createPhotonPublicI18nValue } from "./helpers/public-i18n";
import type { PublicPhotonResolvedPage } from "./server/public-page-projection";
import type { PhotonSdkStudioConfig } from "./sdk-types";
import type { PhotonVersionedStateTransport } from "./versioned-state";

type PhotonAuthStateLike = {
	user?: {
		email?: string | null;
		permissions?: string[] | null;
		role?: string | null;
	} | null;
} | null;

const mergePhotonVersionedStateDefinitions = (
	...groups: readonly (readonly PhotonVersionedStateDefinition[])[]
): PhotonVersionedStateDefinition[] => {
	const seen = new Set<string>();
	const merged: PhotonVersionedStateDefinition[] = [];

	for (const definition of groups.flat()) {
		const key = definition.aggregateType;

		if (seen.has(key)) {
			continue;
		}

		seen.add(key);
		merged.push(definition);
	}

	return merged;
};

export type PhotonClientPageWrapperInput<TPage> = {
	children: ReactNode;
	page: TPage;
	kind: "admin" | "public";
	services: PhotonAppServiceMap;
};

export type PhotonClientDialogProps = {
	open: boolean;
	onOpenChange: (open: boolean) => void;
	onSuccess: () => Promise<void>;
	defaultMode?: "login" | "register";
	title?: string;
	description?: string;
	redirectTo?: string | null;
	fallbackRedirectTo?: string | null;
	refreshOnSuccess?: boolean;
};

export type PhotonClientDialogComponent = (
	props: PhotonClientDialogProps,
) => ReactNode;

export type PhotonClientRouterConfig = {
	Link?: ComponentType<any>;
	useRouter?: () => any;
};

export type PhotonClientAuthBinding = {
	useContext?: () => PhotonAdminAuthContext<any>;
	Dialog?: PhotonClientDialogComponent;
	pages?: Record<string, PhotonClientAuthPageComponent>;
};

export type PhotonClientAuthPageComponent = ComponentType<{
	redirectTo?: string | null;
	token?: string | null;
	email?: string | null;
}>;

export type PhotonClientModule = {
	name?: string;
	setup?: (input: {
		app: PhotonApp;
		services: PhotonAppServiceMap;
		api?: PhotonApiTransport;
		link?: ComponentType<any>;
		setRequestLocale?: PhotonRequestLocaleSetter;
	}) => void;
	adminPageDecorators?: readonly PhotonRuntimePageDecorator<any>[];
	publicPageDecorators?: readonly PhotonRuntimePageDecorator<any>[];
	adminPageWrappers?: readonly ((
		input: PhotonClientPageWrapperInput<any>,
	) => ReactNode)[];
	publicPageWrappers?: readonly ((
		input: PhotonClientPageWrapperInput<any>,
	) => ReactNode)[];
	adminAuthSuccessHandlers?: readonly ((
		input: { services: PhotonAppServiceMap },
	) => void | Promise<void>)[];
	publicAuthSuccessHandlers?: readonly ((
		input: { services: PhotonAppServiceMap },
	) => void | Promise<void>)[];
	authDialogs?: {
		admin?: PhotonAppAuthDialogConfig;
		public?: PhotonAppAuthDialogConfig;
	};
	requestAuthActions?: {
		admin?: PhotonInteractionActionPresentation;
		public?: PhotonInteractionActionPresentation;
	};
};

export const createPhotonClientModule = <TModule extends PhotonClientModule>(
	module: TModule,
) => module;

export type PhotonSystemKitOverride =
	| PhotonRegistryEntry
	| null
	| ((defaults: { systemKit: PhotonRegistryEntry }) =>
		| PhotonRegistryEntry
		| null);

export const resolvePhotonSystemKitOverride = (
	override: PhotonSystemKitOverride | undefined,
	defaultKit: PhotonRegistryEntry,
): PhotonRegistryEntry | null => {
	if (override === undefined) return defaultKit;
	if (override === null) return null;
	if (typeof override === "function")
		return override({ systemKit: defaultKit });
	return override;
};

export type PhotonHostSurfaceRendererFactoriesInput = {
	defaultRenderers: PhotonInteractionSurfaceRendererMap;
};

export type PhotonHostSurfaceRendererFactories = (
	input: PhotonHostSurfaceRendererFactoriesInput,
) => PhotonInteractionSurfaceRendererMap;

type PhotonClientAppOptions = {
	api?: PhotonApiTransport;
	link?: ComponentType<any>;
	setRequestLocale?: PhotonRequestLocaleSetter;
	services?: PhotonAppServiceMap;
	router?: PhotonClientRouterConfig;
	locale?: {
		setRequestLocale?: PhotonRequestLocaleSetter;
	};
	modules?: readonly PhotonClientModule[];
	kits?: readonly PhotonRegistryEntry[];
	publicKits?: readonly PhotonRegistryEntry[];
	/**
	 * Override the implicit `photonSystemKit` that is otherwise
	 * prepended to `kits`. Pass a kit value to swap it, a function to
	 * compose on top of the default, or `null` to disable the system
	 * kit entirely. Omitted = default behavior (prepend the built-in
	 * `photonSystemKit`).
	 */
	systemKit?: PhotonSystemKitOverride;
	/** Same override semantics as `systemKit`, applied to `publicKits`. */
	publicSystemKit?: PhotonSystemKitOverride;
	useAuthContext?: () => PhotonAdminAuthContext<any>;
	useRouter?: () => any;
	auth?: PhotonClientAuthBinding;
	demoRuntime?: Record<string, unknown>;
	adminInteractionSurfaceRenderers?: PhotonHostSurfaceRendererFactories;
	publicInteractionSurfaceRenderers?: PhotonHostSurfaceRendererFactories;
};

export type PhotonAdminPageProps = {
	initialPage: Parameters<typeof PhotonNextjsPage>[0]["initialPage"];
	initialAuthState: PhotonAuthStateLike;
	initialWorkspaceDashboard: Parameters<
		typeof PhotonNextjsPage
	>[0]["initialWorkspaceDashboard"];
	initialRequestedSelection: Parameters<
		typeof PhotonNextjsPage
	>[0]["initialRequestedSelection"];
	initialSearchSnapshot: Parameters<
		typeof PhotonNextjsPage
	>[0]["initialSearchSnapshot"];
	initialStudioUiState: Parameters<
		typeof PhotonNextjsPage
	>[0]["initialStudioUiState"];
	initialMode: Parameters<typeof PhotonNextjsPage>[0]["initialMode"];
	currentPath: string;
	routeLocale: string;
	contentLocale: string;
	initialInterfaceMessages?: Record<string, unknown>;
};

export type PhotonPublicPageProps = {
	initialPage: PublicPhotonResolvedPage;
	initialAuthState: PhotonAuthStateLike;
	currentPath: string;
	routeLocale: string;
	contentLocale: string;
	initialInterfaceMessages?: Record<string, unknown>;
};

type PhotonAdminAuthContext<TAuthState> = {
	state: TAuthState | null | undefined;
	refreshSession: () => Promise<void>;
	logout: (options?: { redirectTo?: string | null }) => Promise<void>;
};

type PhotonPublicAuthContext<TAuthState> = {
	state: TAuthState | null | undefined;
};

type PhotonAdminPageFactoryOptions<
	TAuthState extends PhotonAuthStateLike,
	TI18nValue extends PhotonI18nValue,
> = {
	useAuthContext: () => PhotonAdminAuthContext<TAuthState>;
	useRouter: () => any;
	renderAuthDialog?: (input: {
		open: boolean;
		onOpenChange: (open: boolean) => void;
		onSuccess: () => Promise<void>;
	}) => ReactNode;
	createI18n?: PhotonSdkStudioConfig<TI18nValue>["createI18n"];
	supportedRouteLocales?: readonly string[];
	demoRuntime?: Record<string, unknown>;
};

type PhotonPublicPageFactoryOptions<
	TAuthState extends PhotonAuthStateLike,
	TI18nValue extends PhotonI18nValue,
> = {
	useAuthContext: () => PhotonPublicAuthContext<TAuthState>;
	useRouter: () => any;
	renderAuthDialog?: (input: {
		open: boolean;
		onOpenChange: (open: boolean) => void;
		onSuccess: () => Promise<void>;
	}) => ReactNode;
	createI18n?: (input: {
		routeLocale: string;
		contentLocale: string;
		page: PublicPhotonResolvedPage;
	}) => TI18nValue;
};

type PhotonClientModuleBinding = {
	module: PhotonClientModule;
	services: PhotonAppServiceMap;
};

type PhotonClientBoundDecorator = {
	decorator: PhotonRuntimePageDecorator<any>;
	services: PhotonAppServiceMap;
};

type PhotonClientBoundWrapper<TPage = any> = {
	wrap: (input: PhotonClientPageWrapperInput<TPage>) => ReactNode;
	services: PhotonAppServiceMap;
};

// Cache for messages loaded via messagesLoader — populated lazily per locale.
const _dynamicMessages = new Map<string, Record<string, unknown>>();
const _pendingDynamicMessages = new Map<
	string,
	Promise<Record<string, unknown>>
>();

const missingBoundDependencyError = (label: string) =>
	new Error(`Photon client app is missing bound ${label}.`);

const wrapWithPageWrappers = <TPage,>(
	children: ReactNode,
	page: TPage,
	kind: "admin" | "public",
	wrappers: readonly PhotonClientBoundWrapper<TPage>[],
) =>
	wrappers.reduceRight(
		(nextChildren, binding) =>
			binding.wrap({
				children: nextChildren,
				page,
				kind,
				services: binding.services,
			}),
		children,
	);

const resolveRequiredValue = <T,>(value: T | undefined, label: string): T => {
	if (value === undefined) {
		throw missingBoundDependencyError(label);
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

const toFallbackLocales = (
	routeLocales: readonly string[],
	defaultRouteLocale: string,
) =>
	routeLocales.map((code, index) => ({
		code,
		label: code.toUpperCase(),
		status: "active" as const,
		isDefault: code === defaultRouteLocale,
		sortOrder: index,
	}));

const resolveLastDialogConfig = (
	modules: readonly PhotonClientModuleBinding[],
	kind: "admin" | "public",
) =>
	[...modules]
		.reverse()
		.map((binding) => binding.module.authDialogs?.[kind])
		.find((config): config is PhotonAppAuthDialogConfig => config !== undefined);

const resolveLastRequestAuthAction = (
	modules: readonly PhotonClientModuleBinding[],
	kind: "admin" | "public",
) =>
	[...modules]
		.reverse()
		.map((binding) => binding.module.requestAuthActions?.[kind])
		.find(
			(action): action is PhotonInteractionActionPresentation =>
				action !== undefined,
		);

const readSurfaceStringProp = (
	props: Record<string, unknown>,
	key: string,
): string | undefined =>
	typeof props[key] === "string" && props[key].trim() !== ""
		? props[key]
		: undefined;

const resolveAuthDialogSurfaceConfig = (
	base: PhotonAppAuthDialogConfig | undefined,
	request: PhotonInteractionSurfaceRendererProps["request"],
): PhotonAppAuthDialogConfig => ({
	...(base ?? {}),
	title: readSurfaceStringProp(request.props, "title") ?? base?.title,
	description:
		readSurfaceStringProp(request.props, "description") ?? base?.description,
	defaultMode:
		request.props.defaultMode === "register" ||
		request.props.defaultMode === "login"
				? request.props.defaultMode
				: base?.defaultMode,
	});

const ensurePhotonSdkLocaleMessages = async (
	i18n: PhotonApp["config"]["i18n"],
	locale: string,
) => {
	if (
		!shouldLoadPhotonSdkMessages({
			staticMessages: i18n.messages,
			dynamicMessages: _dynamicMessages,
			locale,
		})
	) {
		return resolvePhotonSdkMessages({
			staticMessages: i18n.messages,
			dynamicMessages: _dynamicMessages,
			locale,
			defaultLocale: i18n.defaultInterfaceLocale,
		});
	}

	const pending = _pendingDynamicMessages.get(locale);

	if (pending) {
		return pending;
	}

	if (!i18n.messagesLoader) {
		return resolvePhotonSdkMessages({
			staticMessages: i18n.messages,
			dynamicMessages: _dynamicMessages,
			locale,
			defaultLocale: i18n.defaultInterfaceLocale,
		});
	}

	const nextPending = i18n.messagesLoader(locale)
		.then((loaded) => {
			primePhotonSdkMessages(_dynamicMessages, locale, loaded);
			return loaded;
		})
		.finally(() => {
			_pendingDynamicMessages.delete(locale);
		});

	_pendingDynamicMessages.set(locale, nextPending);
	return nextPending;
};

export const createPhotonClientApp = (
	app: PhotonApp,
	options: PhotonClientAppOptions = {},
) => {
	const resolvedSetRequestLocale =
		options.locale?.setRequestLocale ?? options.setRequestLocale;
	const resolvedLink =
		options.router?.Link ?? options.link;
	const resolvedUseRouter =
		options.router?.useRouter ?? options.useRouter;
	const resolvedUseAuthContext =
		options.auth?.useContext ?? options.useAuthContext;
	const resolvedAuthPageComponents = options.auth?.pages ?? {};
	const bindServices: PhotonAppServiceMap = {
		...(options.services ?? {}),
		...(options.api ? { http: options.api } : {}),
	};
	const resolvedApi =
		options.api ??
		(options.services?.http as PhotonApiTransport | undefined) ??
		(app.config.services.http as PhotonApiTransport | undefined);
	const appModuleBindings: PhotonClientModuleBinding[] = (
		app.config.modules ?? []
	)
		.flatMap((module) =>
			module.client
				? [
						{
							module: createPhotonClientModule({
								name: module.name,
								...module.client,
							}),
							services: resolveModuleServices(
								app.config.services,
								module.services,
								bindServices,
							),
						},
					]
				: [],
		);
	const legacyModuleBindings: PhotonClientModuleBinding[] = [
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
	const adminSystemKit = resolvePhotonSystemKitOverride(
		options.systemKit,
		photonSystemKit,
	);
	const publicSystemKit = resolvePhotonSystemKitOverride(
		options.publicSystemKit,
		photonPublicSystemKit,
	);
	const adminRuntime = createPhotonAdminRuntime([
		...(adminSystemKit ? [adminSystemKit] : []),
		...(options.kits ?? []),
	]);
	const adminVersionedState = mergePhotonVersionedStateDefinitions(
		adminRuntime.versionedState,
		app.config.versionedState,
	);
	const publicRuntime = createPhotonRuntime([
		...(publicSystemKit ? [publicSystemKit] : []),
		...(options.publicKits ?? []),
	]);
	// Hand the resolved interaction surfaces to the demo workspace runtime
	// so newly-created demo profiles get every surface's defaults
	// materialized into site.settings at creation time. The Laravel
	// CreatePhotonProfileController handles its own seeding via the
	// `mergePhotonProfileSeedIntoSiteSettings` helper.
	setPhotonDemoSeedSurfaces(adminRuntime.interactionSurfaces ?? null);
	const pageService = resolvedApi
		? createPhotonPageService(resolvedApi, app.config.api)
		: undefined;
	const workspaceService = resolvedApi
		? createPhotonWorkspaceService(resolvedApi, app.config.api)
		: undefined;
	const versionedStateTransport = app.config.services
		.versionedState as PhotonVersionedStateTransport | undefined;
	const adminPageDecorators: PhotonClientBoundDecorator[] = modules.flatMap(
		(binding) =>
			(binding.module.adminPageDecorators ?? []).map((decorator) => ({
				decorator,
				services: binding.services,
			})),
	);
	const publicPageDecorators: PhotonClientBoundDecorator[] = modules.flatMap(
		(binding) =>
			(binding.module.publicPageDecorators ?? []).map((decorator) => ({
				decorator,
				services: binding.services,
			})),
	);
	const adminPageWrappers: PhotonClientBoundWrapper[] = modules.flatMap(
		(binding) =>
			(binding.module.adminPageWrappers ?? []).map((wrap) => ({
				wrap,
				services: binding.services,
			})),
	);
	const publicPageWrappers: PhotonClientBoundWrapper[] = modules.flatMap(
		(binding) =>
			(binding.module.publicPageWrappers ?? []).map((wrap) => ({
				wrap,
				services: binding.services,
			})),
	);
	const adminAuthSuccessHandlers = modules.flatMap((binding) =>
		(binding.module.adminAuthSuccessHandlers ?? []).map((handler) => ({
			handler,
			services: binding.services,
		})),
	);
	const publicAuthSuccessHandlers = modules.flatMap((binding) =>
		(binding.module.publicAuthSuccessHandlers ?? []).map((handler) => ({
			handler,
			services: binding.services,
		})),
	);
	const adminPrefixes = [
		navigation.adminPathPrefix,
		...(app.config.routes.adminAliases ?? []),
	].filter((prefix): prefix is string => Boolean(prefix));
	const adminAuthDialogConfig = resolveLastDialogConfig(modules, "admin");
	const publicAuthDialogConfig = resolveLastDialogConfig(modules, "public");
	const adminRequestAuthAction = resolveLastRequestAuthAction(modules, "admin");
	const publicRequestAuthAction = resolveLastRequestAuthAction(modules, "public");
	const fallbackLocales = toFallbackLocales(
		app.config.i18n.routeLocales,
		app.config.i18n.defaultRouteLocale,
	);
	const interfaceLocales = app.config.i18n.interfaceLocales.map((locale) => ({
		code: locale.code as PhotonSdkInterfaceLocale,
		label: locale.label,
	}));

	for (const binding of modules) {
		binding.module.setup?.({
			app,
			services: binding.services,
			api: binding.services.http as PhotonApiTransport | undefined,
			link: resolvedLink,
			setRequestLocale: resolvedSetRequestLocale,
		});
	}

	const requireLink = (link?: ComponentType<any>) => {
		const nextLink = link ?? resolvedLink;

		if (!nextLink) {
			throw missingBoundDependencyError("link component");
		}

		return nextLink;
	};

	const requireApi = (api?: PhotonApiTransport) => {
		const nextApi = api ?? resolvedApi;

		if (!nextApi) {
			throw missingBoundDependencyError("api transport");
		}

		return nextApi;
	};

	const translate = (
		locale: string,
		key: string | undefined,
		fallback?: string,
	) => {
		if (!key) {
			return fallback ?? "";
		}

		const messages = resolvePhotonSdkMessages({
			staticMessages: app.config.i18n.messages,
			dynamicMessages: _dynamicMessages,
			locale,
			defaultLocale: app.config.i18n.defaultInterfaceLocale,
		});

		return readPhotonSdkMessage(messages, key, fallback) ?? fallback ?? key;
	};

	const resolvePublicInterfaceLocale = (routeLocale: string) =>
		interfaceLocales.find((locale) => locale.code === routeLocale)?.code ??
		(app.config.i18n.defaultInterfaceLocale as PhotonSdkInterfaceLocale);

	const renderBoundDialog = ({
		config,
		routeLocale,
		input,
	}: {
		config?: PhotonAppAuthDialogConfig;
		routeLocale: string;
		input: {
			open: boolean;
			onOpenChange: (open: boolean) => void;
			onSuccess: () => Promise<void>;
		};
	}) => {
		const Dialog = options.auth?.Dialog;

		if (!Dialog) {
			throw missingBoundDependencyError("auth dialog component");
		}

		const interfaceLocale = resolvePublicInterfaceLocale(routeLocale);

		return (
			<Dialog
				open={input.open}
				onOpenChange={input.onOpenChange}
				onSuccess={input.onSuccess}
				defaultMode={config?.defaultMode}
				title={translate(interfaceLocale, config?.titleKey, config?.title)}
				description={translate(
					interfaceLocale,
					config?.descriptionKey,
					config?.description,
				)}
				redirectTo={null}
				fallbackRedirectTo={null}
				refreshOnSuccess
			/>
		);
	};

	const createDefaultAdminI18n = ({
		routeLocale,
		contentLocale,
		interfaceLocale,
		site,
	}: {
		routeLocale: string;
		contentLocale: string;
		interfaceLocale: string;
		site: unknown;
	}) =>
		createPhotonPublicI18nValue({
			locale: routeLocale,
			contentLocale,
			interfaceLocale,
			site: site as Parameters<typeof createPhotonPublicI18nValue>[0]["site"],
			fallbackLocales,
			interfaceLocales,
			translate: (key, fallback) =>
				translate(interfaceLocale, key, fallback) ?? fallback ?? key,
		});

	const createDefaultPublicI18n = ({
		routeLocale,
		contentLocale,
		page,
	}: {
		routeLocale: string;
		contentLocale: string;
		page: PublicPhotonResolvedPage;
	}) => {
		const interfaceLocale = resolvePublicInterfaceLocale(routeLocale);

		return createPhotonPublicI18nValue({
			locale: routeLocale,
			contentLocale,
			interfaceLocale,
			site: page.site,
			fallbackLocales,
			interfaceLocales,
			translate: (key, fallback) =>
				translate(interfaceLocale, key, fallback) ?? fallback ?? key,
		});
	};

	const createAdminPage = <
		TAuthState extends PhotonAuthStateLike,
		TI18nValue extends PhotonI18nValue,
	>({
		useAuthContext,
		useRouter,
		renderAuthDialog,
		createI18n,
		supportedRouteLocales,
		demoRuntime,
	}: PhotonAdminPageFactoryOptions<TAuthState, TI18nValue>) => {
		const PhotonAppLink = createPhotonNextLinkComponent(requireLink(), {
			internalPathPrefix: navigation.adminPathPrefix,
			adminPrefixes,
		});
		const resolvedPageService = resolveRequiredValue(pageService, "page service");
		const resolvedWorkspaceService = resolveRequiredValue(
			workspaceService,
			"workspace service",
		);
		const boundSetRequestLocale = resolveRequiredValue(
			resolvedSetRequestLocale,
			"request locale setter",
		);
		const resolvedCreateI18n = resolveRequiredValue(
			createI18n ??
				(app.config.i18n.createI18n as
					| PhotonSdkStudioConfig<TI18nValue>["createI18n"]
					| undefined) ??
				((createDefaultAdminI18n as unknown) as PhotonSdkStudioConfig<
					TI18nValue
				>["createI18n"]),
			"admin i18n factory",
		);

		return ({
			initialPage,
			initialAuthState,
			initialWorkspaceDashboard,
			initialRequestedSelection,
			initialSearchSnapshot,
			initialStudioUiState,
			initialMode,
			currentPath,
			routeLocale,
			contentLocale,
			initialInterfaceMessages,
		}: PhotonAdminPageProps) => {
			const initialInterfaceLocale =
				resolvePhotonSdkInterfaceLocale(
					null,
					routeLocale,
					interfaceLocales.map((locale) => locale.code),
				) ?? app.config.i18n.defaultInterfaceLocale;
			primePhotonSdkMessages(
				_dynamicMessages,
				initialInterfaceLocale,
				initialInterfaceMessages,
			);
			const router = useRouter();
			const pathname = usePathname();
			const searchParams = useSearchParams();
			const { state, refreshSession, logout } = useAuthContext();
			const [routeAuthState, setRouteAuthState] = useState(initialAuthState);
			const [, setMessageRevision] = useState(0);
			const authState = state ?? routeAuthState;
			const interfaceMessageLocales = useMemo(
				() =>
					Array.from(
						new Set([
							initialInterfaceLocale,
							...interfaceLocales.map((locale) => locale.code),
						]),
					),
				[initialInterfaceLocale],
			);
			const linkFactory = useCallback(
				(href: string, options?: { locale?: string | null }) =>
					resolvePhotonNextHref({
						href,
						locale: options?.locale,
						currentPathname: pathname,
						currentSearchParams: new URLSearchParams(searchParams.toString()),
						internalPathPrefix: navigation.adminPathPrefix,
						adminPrefixes,
					}),
				[pathname, searchParams],
			);
			const prefetchRoute = useCallback(
				(href: string) => {
					if (typeof router.prefetch !== "function") {
						return;
					}

					router.prefetch(href);
				},
				[router],
			);

			useEffect(() => {
				setRouteAuthState(initialAuthState);
			}, [initialAuthState]);

			useEffect(() => {
				if (
					!interfaceMessageLocales.some((locale) =>
						shouldLoadPhotonSdkMessages({
							staticMessages: app.config.i18n.messages,
							dynamicMessages: _dynamicMessages,
							locale,
						}),
					)
				) {
					return;
				}

				let cancelled = false;

				void Promise.all(
					interfaceMessageLocales.map((locale) =>
						ensurePhotonSdkLocaleMessages(app.config.i18n, locale),
					),
				).then(() => {
					if (!cancelled) {
						setMessageRevision((current) => current + 1);
					}
				});

				return () => {
					cancelled = true;
				};
			}, [interfaceMessageLocales]);

			const handleLogout = useCallback(
				async (logoutOptions?: { redirectTo?: string | null }) => {
					setRouteAuthState(null);
					await logout(logoutOptions);
				},
				[logout],
			);
			const access = resolvePhotonAccess(authState, {
				demoAccessAllowed:
					process.env.NEXT_PUBLIC_PHOTON_DEMO_ACCESS === "true",
			});
			const services = useMemo(
				() =>
					access.isDemoAccess
						? {
								pageService: resolvedPageService,
								workspaceService: resolvedWorkspaceService,
								setRequestLocale: boundSetRequestLocale,
								...(demoRuntime ?? {}),
							}
						: {
								pageService: resolvedPageService,
								workspaceService: resolvedWorkspaceService,
								setRequestLocale: boundSetRequestLocale,
							},
				[
					access.isDemoAccess,
					demoRuntime,
					resolvedPageService,
					boundSetRequestLocale,
					resolvedWorkspaceService,
				],
			);
			const decorateRuntimePage = useCallback(
				(page: PhotonAdminPageProps["initialPage"], input: {
					path: string;
					search: string;
				}) =>
					withPhotonAuthResource(
						adminPageDecorators.reduce(
							(nextPage, binding) =>
								binding.decorator(nextPage, {
									...input,
									services: binding.services,
								}),
							page,
						),
						authState,
					),
				[authState],
			);
			const runtimePageService = useMemo(
				() =>
					createPhotonClientRuntimePageService({
						pageService: services.pageService,
						initialSearchSnapshot,
						decoratePage: decorateRuntimePage,
					}),
				[decorateRuntimePage, initialSearchSnapshot, services.pageService],
			);
				const initialPageWithRuntimeResources = useMemo(
					() =>
						decorateRuntimePage(initialPage, {
						path: currentPath,
						search: initialSearchSnapshot ?? "",
					}),
				[
					currentPath,
					decorateRuntimePage,
					initialPage,
						initialSearchSnapshot,
					],
				);
				const interactionSurfaceRenderers =
					useMemo<PhotonInteractionSurfaceRendererMap>(
						() => {
							const defaultRenderers: PhotonInteractionSurfaceRendererMap = {
								"auth.dialog": ({
									open,
									onOpenChange,
									request,
									previewMode,
									onComplete,
								}: PhotonInteractionSurfaceRendererProps) => {
									if (previewMode && previewMode !== "runtime") {
										return null;
									}
									const config = resolveAuthDialogSurfaceConfig(
										adminAuthDialogConfig,
										request,
									);
									return (
										renderAuthDialog ??
										((input) =>
											renderBoundDialog({
												config,
												routeLocale,
												input,
											}))
									)({
										open,
										onOpenChange,
										onSuccess: async () => {
											for (const binding of adminAuthSuccessHandlers) {
												await binding.handler({
													services: binding.services,
												});
											}
											await refreshSession();
											if (onComplete) {
												onComplete();
											} else {
												onOpenChange(false);
											}
										},
									});
								},
							};
							return options.adminInteractionSurfaceRenderers
								? options.adminInteractionSurfaceRenderers({
										defaultRenderers,
									})
								: defaultRenderers;
						},
						[refreshSession, renderAuthDialog, routeLocale],
					);
				const wrappedPage = wrapWithPageWrappers(
					<PhotonNextjsPage
					initialPage={initialPageWithRuntimeResources}
					initialWorkspaceDashboard={initialWorkspaceDashboard}
					initialRequestedSelection={initialRequestedSelection}
					initialSearchSnapshot={initialSearchSnapshot}
					initialStudioUiState={initialStudioUiState}
					initialMode={initialMode}
					currentPath={currentPath}
					routeLocale={routeLocale}
					contentLocale={contentLocale}
					auth={{
						userEmail: authState?.user?.email ?? null,
						onRefreshSession: refreshSession,
						onLogout: handleLogout,
						renderDialog: ({ open, onOpenChange, onSuccess }) =>
							(
								renderAuthDialog ??
								((input) =>
									renderBoundDialog({
										config: adminAuthDialogConfig,
										routeLocale,
										input,
									}))
							)({
								open,
								onOpenChange,
								onSuccess: async () => {
									for (const binding of adminAuthSuccessHandlers) {
										await binding.handler({
											services: binding.services,
										});
									}

									await onSuccess();
								},
							}),
					}}
					access={access}
					router={router}
					navigation={navigation}
					services={{
						pageService: runtimePageService,
						workspaceService: services.workspaceService,
						setRequestLocale: services.setRequestLocale,
					}}
					studio={{
							registry: adminRuntime.registry,
							siteFrameExtensions: adminRuntime.siteFrameExtensions,
							siteFrameContributionRegistry:
								app.config.siteFrameContributionRegistry,
							accountTabs: adminRuntime.accountTabs,
								interactionSurfaces: adminRuntime.interactionSurfaces,
								interactionActions: adminRuntime.interactionActions,
								interactionGuards: adminRuntime.interactionGuards,
								interactionGuardEvaluators:
									adminRuntime.interactionGuardEvaluators,
								interactionSurfaceRenderers,
							versionedState: adminVersionedState,
							versionedStateTransport,
							requestAuthAction: adminRequestAuthAction,
							linkComponent: PhotonAppLink,
						linkFactory,
						prefetch: prefetchRoute,
						createI18n: resolvedCreateI18n,
					}}
					supportedRouteLocales={
						supportedRouteLocales ?? app.config.i18n.routeLocales
					}
					interfaceLocaleOptions={interfaceLocales}
					createProfileTree={app.createProfileTree!}
					profileSources={app.profileSources}
				/>,
				initialPageWithRuntimeResources,
				"admin",
				adminPageWrappers,
			);

			return wrappedPage;
		};
	};

	const createPublicPage = <
		TAuthState extends PhotonAuthStateLike,
		TI18nValue extends PhotonI18nValue,
	>({
		useAuthContext,
		useRouter,
		renderAuthDialog,
		createI18n,
	}: PhotonPublicPageFactoryOptions<TAuthState, TI18nValue>) => {
		const PhotonPublicAppLink = createPhotonNextLinkComponent(requireLink(), {
			adminPrefixes,
		});
		const resolvedCreateI18n = resolveRequiredValue(
			createI18n ??
				(app.config.i18n.createPublicI18n as
					| PhotonPublicPageFactoryOptions<TAuthState, TI18nValue>["createI18n"]
					| undefined) ??
				((createDefaultPublicI18n as unknown) as PhotonPublicPageFactoryOptions<
					TAuthState,
					TI18nValue
				>["createI18n"]),
			"public i18n factory",
		);

		return ({
			initialPage,
			initialAuthState,
			currentPath,
			routeLocale,
			contentLocale,
			initialInterfaceMessages,
		}: PhotonPublicPageProps) => {
			const initialInterfaceLocale = resolvePublicInterfaceLocale(routeLocale);
			primePhotonSdkMessages(
				_dynamicMessages,
				initialInterfaceLocale,
				initialInterfaceMessages,
			);
			const router = useRouter();
			const pathname = usePathname();
			const searchParams = useSearchParams();
			const { state } = useAuthContext();
			const [, setMessageRevision] = useState(0);
			const authState = state ?? initialAuthState;
			const interfaceMessageLocales = useMemo(
				() =>
					Array.from(
						new Set([
							initialInterfaceLocale,
							...interfaceLocales.map((locale) => locale.code),
						]),
					),
				[initialInterfaceLocale],
			);
			const linkFactory = useCallback(
				(href: string, options?: { locale?: string | null }) =>
					resolvePhotonNextHref({
						href,
						locale: options?.locale,
						currentPathname: pathname,
						currentSearchParams: new URLSearchParams(searchParams.toString()),
						adminPrefixes,
					}),
				[pathname, searchParams],
			);
			const prefetchPublicPage = useCallback(
				(href: string) => {
					if (typeof router.prefetch !== "function") {
						return;
					}

					router.prefetch(linkFactory(href));
				},
				[linkFactory, router],
			);
			const navigatePublicPage = useCallback(
				(href: string, options?: { replace?: boolean }) => {
					const targetHref = linkFactory(href);

					if (options?.replace && typeof router.replace === "function") {
						router.replace(targetHref);
						return;
					}

					if (typeof router.push === "function") {
						router.push(targetHref);
						return;
					}

					window.location.assign(targetHref);
				},
				[linkFactory, router],
			);
			useEffect(() => {
				if (
					!interfaceMessageLocales.some((locale) =>
						shouldLoadPhotonSdkMessages({
							staticMessages: app.config.i18n.messages,
							dynamicMessages: _dynamicMessages,
							locale,
						}),
					)
				) {
					return;
				}

				let cancelled = false;

				void Promise.all(
					interfaceMessageLocales.map((locale) =>
						ensurePhotonSdkLocaleMessages(app.config.i18n, locale),
					),
				).then(() => {
					if (!cancelled) {
						setMessageRevision((current) => current + 1);
					}
				});

				return () => {
					cancelled = true;
				};
			}, [interfaceMessageLocales]);
			const renderAuthPage = useCallback(
				({ route }: { route: string }) => {
					const AuthPage = resolvedAuthPageComponents[route];

					if (!AuthPage) {
						return null;
					}

					const searchParams =
						typeof window === "undefined"
							? new URLSearchParams()
							: new URLSearchParams(window.location.search);

					return (
						<AuthPage
							redirectTo={searchParams.get("redirectTo") ?? "/"}
							token={searchParams.get("token")}
							email={searchParams.get("email")}
						/>
					);
				},
				[resolvedAuthPageComponents],
			);
			const i18n = useMemo(
				() =>
					resolvedCreateI18n({
						routeLocale,
						contentLocale,
						page: initialPage,
					}),
				[contentLocale, initialPage, routeLocale],
			);
			const searchSite = useMemo(
				() =>
					createPhotonApiSearchHandler({
						api: requireApi(),
						contentLocale,
						apiConfig: app.config.api,
					}),
				[contentLocale],
			);
			const interactionSurfaceRenderers =
				useMemo<PhotonInteractionSurfaceRendererMap>(
					() => {
						const defaultRenderers: PhotonInteractionSurfaceRendererMap = {
							"auth.dialog": ({
								open,
								onOpenChange,
								request,
								previewMode,
								onComplete,
							}: PhotonInteractionSurfaceRendererProps) => {
								if (previewMode && previewMode !== "runtime") {
									return null;
								}
								const config = resolveAuthDialogSurfaceConfig(
									publicAuthDialogConfig,
									request,
								);
								return (
									renderAuthDialog ??
									((input) =>
										renderBoundDialog({
											config,
											routeLocale,
											input,
										}))
								)({
									open,
									onOpenChange,
									onSuccess: async () => {
										for (const binding of publicAuthSuccessHandlers) {
											await binding.handler({
												services: binding.services,
											});
										}
										if (onComplete) {
											onComplete();
										} else {
											onOpenChange(false);
										}
									},
								});
							},
						};
						return options.publicInteractionSurfaceRenderers
							? options.publicInteractionSurfaceRenderers({
									defaultRenderers,
								})
							: defaultRenderers;
					},
					[renderAuthDialog, routeLocale],
				);
			const decoratedPage = useMemo(
				() =>
					publicPageDecorators.reduce(
						(nextPage, binding) =>
							binding.decorator(nextPage, {
								path: currentPath,
								search: "",
								services: binding.services,
							}),
						initialPage,
					),
				[currentPath, initialPage],
			);
			const routeContextValues = useMemo(
				() =>
					resolveRouteContext(
						publicRuntime.routeContextFields,
						decoratedPage.document?.routePatterns,
						currentPath,
					).values,
				[
					currentPath,
					decoratedPage.document?.routePatterns,
					publicRuntime.routeContextFields,
				],
			);
			const wrappedPage = wrapWithPageWrappers(
				<>
					<PhotonPublicNextPage
						initialPage={decoratedPage}
						authState={authState}
						routeContextFields={publicRuntime.routeContextFields}
						routeContextValues={routeContextValues}
							registry={publicRuntime.registry}
							siteFrameExtensions={publicRuntime.siteFrameExtensions}
								siteFrameContributionRegistry={
									app.config.siteFrameContributionRegistry
								}
								accountTabs={publicRuntime.accountTabs}
								interactionSurfaces={publicRuntime.interactionSurfaces}
								interactionActions={publicRuntime.interactionActions}
								interactionGuards={publicRuntime.interactionGuards}
								interactionGuardEvaluators={
									publicRuntime.interactionGuardEvaluators
								}
								interactionSurfaceRenderers={interactionSurfaceRenderers}
							requestAuthAction={publicRequestAuthAction}
							linkComponent={PhotonPublicAppLink}
						linkFactory={linkFactory}
						navigate={navigatePublicPage}
						prefetch={prefetchPublicPage}
							renderAuthPage={renderAuthPage}
							navigation={navigation}
							searchSite={searchSite}
							i18n={i18n}
						/>
					</>,
				decoratedPage,
				"public",
				publicPageWrappers,
			);

			usePhotonPublicAdminShortcut({
				currentPath,
				routeLocale,
				router,
				adminPathPrefix: navigation.adminPathPrefix,
			});

			return wrappedPage;
		};
	};

	const AdminPage =
		resolvedUseAuthContext && resolvedUseRouter
			? createAdminPage({
					useAuthContext: resolvedUseAuthContext,
					useRouter: resolvedUseRouter,
					demoRuntime: options.demoRuntime,
				})
			: undefined;
	const PublicPage =
		resolvedUseAuthContext && resolvedUseRouter
			? createPublicPage({
					useAuthContext: () => {
						const auth = resolvedUseAuthContext();

						return {
							state: auth.state,
						};
					},
					useRouter: resolvedUseRouter,
				})
			: undefined;

	return {
		app,
		config: app.config,
		navigation,
		runtime: adminRuntime,
		publicRuntime,
		pageService,
		workspaceService,
		setRequestLocale: resolvedSetRequestLocale,
		profileSources: app.profileSources,
		createProfileTree: app.createProfileTree,
		createLinkComponent: (link?: ComponentType<any>) =>
			createPhotonNextLinkComponent(requireLink(link), {
				adminPrefixes,
			}),
		createAdminLinkComponent: (link?: ComponentType<any>) =>
			createPhotonNextLinkComponent(requireLink(link), {
				internalPathPrefix: navigation.adminPathPrefix,
				adminPrefixes,
			}),
		createApiSearchHandler: ({
			api,
			contentLocale,
		}: {
			api?: PhotonApiTransport;
			contentLocale: string;
		}) =>
			createPhotonApiSearchHandler({
				api: requireApi(api),
				contentLocale,
				apiConfig: app.config.api,
			}),
		usePublicAdminShortcut: (
			input: Omit<PhotonPublicAdminShortcutInput, "adminPathPrefix">,
		) =>
			usePhotonPublicAdminShortcut({
				...input,
				adminPathPrefix: navigation.adminPathPrefix,
				modeQueryKey: app.config.routes.queryKeys.mode,
			}),
		createAdminPage,
		createPublicPage,
		...(AdminPage ? { AdminPage } : {}),
		...(PublicPage ? { PublicPage } : {}),
	};
};

export type PhotonClientApp = ReturnType<typeof createPhotonClientApp>;
