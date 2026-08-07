import type {
	PhotonAnySiteFrameContribution,
	PhotonDocument,
	PhotonDocumentsMap,
	PhotonInteractionActionPresentation,
	PhotonNavigationConfig,
	PhotonSiteFrameContributionRegistry,
	PhotonSlot,
	PhotonSlotRegistry,
	PhotonVersionedStateDefinition,
} from "@init/photon";
import {
	createPhotonSiteFrameContributionRegistry,
	createPhotonSlotRegistry,
	photonCoreSiteFrameSlots,
} from "@init/photon";
import type { Metadata } from "next";
import type { ReactNode } from "react";
import type {
	PhotonSdkProfileSources,
	PhotonSdkProfileTreeResolver,
	PhotonSdkStarterProfileTreeFactory,
} from "./sdk-types";

export type PhotonAppApiConfig = {
	apiOrigin?: string;
	photonPrefix: string;
	profilesPrefix: string;
	uploadsPrefix: string;
};

export type PhotonAppRoutesConfig = PhotonNavigationConfig & {
	adminAliases?: readonly string[];
};

export type PhotonAppServiceMap = Record<string, unknown> & {
	http?: unknown;
};

export type PhotonAppLocaleOption =
	| string
	| {
			code: string;
			label: string;
	  };

export type PhotonAppI18nConfig = {
	routeLocales?: readonly string[];
	defaultRouteLocale?: string;
	interfaceLocales?: readonly PhotonAppLocaleOption[];
	defaultInterfaceLocale?: string;
	messages?: Record<string, Record<string, unknown>>;
	messagesLoader?: (locale: string) => Promise<Record<string, unknown>>;
	createI18n?: ((input: {
		routeLocale: string;
		contentLocale: string;
		interfaceLocale: string;
		site: unknown;
		interfaceLocales: Array<{
			code: string;
			label: string;
		}>;
	}) => unknown) | undefined;
	createPublicI18n?: ((input: {
		routeLocale: string;
		contentLocale: string;
		page: unknown;
	}) => unknown) | undefined;
};

export type PhotonAppAuthDialogConfig = {
	title?: string;
	titleKey?: string;
	description?: string;
	descriptionKey?: string;
	defaultMode?: "login" | "register";
};

export type PhotonAppPublicRouteContribution = {
	match: (input: {
		path?: string[];
		routeLocale: string;
		searchParams: Record<string, string | string[] | undefined>;
	}) => boolean;
	render: (input: {
		path?: string[];
		routeLocale: string;
		searchParams: Record<string, string | string[] | undefined>;
	}) => ReactNode | Promise<ReactNode>;
	metadata?: (input: {
		path?: string[];
		routeLocale: string;
		searchParams: Record<string, string | string[] | undefined>;
	}) => Metadata | Promise<Metadata>;
};

export type PhotonAppPublicPageAccessGuardResult =
	| {
			type: "redirect";
			href: string;
	  }
	| null
	| undefined;

export type PhotonAppPublicPageAccessGuard = (input: {
	path?: string[];
	routeLocale: string;
	searchParams: Record<string, string | string[] | undefined>;
	context: any;
}) => PhotonAppPublicPageAccessGuardResult;

export type PhotonAppModuleServiceMap = Record<string, unknown | "inherit">;

export type PhotonAppClientModuleConfig = {
	setup?: (input: {
		app: unknown;
		services: PhotonAppServiceMap;
		api?: unknown;
		link?: unknown;
		setRequestLocale?: unknown;
	}) => void;
	adminPageDecorators?: readonly ((
		page: any,
		input: {
			path: string;
			search: string;
			services?: PhotonAppServiceMap;
		},
	) => any)[];
	publicPageDecorators?: readonly ((
		page: any,
		input: {
			path: string;
			search: string;
			services?: PhotonAppServiceMap;
		},
	) => any)[];
	adminPageWrappers?: readonly ((
		input: {
			children: ReactNode;
			page: any;
			kind: "admin" | "public";
			services: PhotonAppServiceMap;
		},
	) => ReactNode)[];
	publicPageWrappers?: readonly ((
		input: {
			children: ReactNode;
			page: any;
			kind: "admin" | "public";
			services: PhotonAppServiceMap;
		},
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

export type PhotonAppServerModuleConfig = {
	setup?: (input: {
		app: unknown;
		services: PhotonAppServiceMap;
		api?: unknown;
		setRequestLocale?: unknown;
	}) => void;
	pageDecorators?: readonly ((
		path: string,
		page: any,
		input?: {
			services?: PhotonAppServiceMap;
		},
	) => any)[];
	searchProviders?: readonly ((
		query: string,
		limit: number,
		options?: Record<string, unknown> & {
			services?: PhotonAppServiceMap;
		},
	) => Promise<any[]>)[];
	publicRoutes?: readonly PhotonAppPublicRouteContribution[];
	publicPageAccessGuards?: readonly PhotonAppPublicPageAccessGuard[];
};

export type PhotonAppConfig = {
	routes?: PhotonAppRoutesConfig;
	api?: Partial<PhotonAppApiConfig>;
	i18n?: PhotonAppI18nConfig;
	services?: PhotonAppServiceMap;
	modules?: readonly PhotonAppModule[];
	packagedDocuments?: {
		documents?: PhotonDocumentsMap;
		accountDocument?: PhotonDocument | null;
	};
	profileSources?: PhotonSdkProfileSources;
	profileTreeResolvers?: readonly PhotonSdkProfileTreeResolver[];
	createProfileTree?: PhotonSdkStarterProfileTreeFactory;
	/** Slots declared at the app level (in addition to module-level). */
	slots?: readonly PhotonSlot[];
	/** Site-frame contributions registered at the app level (in addition to module-level). */
	siteFrameContributions?: readonly PhotonAnySiteFrameContribution[];
	/** Versioned-state modules registered at the app level (in addition to module-level). */
	versionedState?: readonly PhotonVersionedStateDefinition[];
};

export type ResolvedPhotonAppConfig = {
	routes: Required<PhotonAppRoutesConfig> & {
		queryKeys: NonNullable<PhotonNavigationConfig["queryKeys"]> & {
			mode: string;
			contentLocale: string;
			profile: string;
			branch: string;
			revision: string;
		};
	};
	api: PhotonAppApiConfig;
	i18n: {
		routeLocales: readonly string[];
		defaultRouteLocale: string;
		interfaceLocales: Array<{
			code: string;
			label: string;
		}>;
		defaultInterfaceLocale: string;
		messages: Record<string, Record<string, unknown>>;
		messagesLoader?: (locale: string) => Promise<Record<string, unknown>>;
		createI18n?: PhotonAppI18nConfig["createI18n"];
		createPublicI18n?: PhotonAppI18nConfig["createPublicI18n"];
	};
	services: PhotonAppServiceMap;
	modules: readonly PhotonAppModule[];
	packagedDocuments: {
		documents?: PhotonDocumentsMap;
		accountDocument?: PhotonDocument | null;
	};
	profileSources?: PhotonSdkProfileSources;
	profileTreeResolvers: readonly PhotonSdkProfileTreeResolver[];
	createProfileTree?: PhotonSdkStarterProfileTreeFactory;
	/**
	 * Aggregated slot declarations from all modules + app-level. Built into
	 * a registry at composition time; consumers receive the registry, not
	 * the raw list. Stored here for inspection / debugging.
	 */
	slots: readonly PhotonSlot[];
	/**
	 * Aggregated site-frame contributions from all modules + app-level.
	 */
	siteFrameContributions: readonly PhotonAnySiteFrameContribution[];
	/**
	 * Slot registry built from {@link slots}. Validated at composition.
	 */
	slotRegistry: PhotonSlotRegistry;
	/**
	 * Site-frame contribution registry built from {@link siteFrameContributions}.
	 * Validated at composition (no duplicate ids, all slots declared,
	 * non-empty packageName per contribution).
	 */
	siteFrameContributionRegistry: PhotonSiteFrameContributionRegistry;
	/**
	 * Aggregated versioned-state modules from all modules + app-level.
	 */
	versionedState: readonly PhotonVersionedStateDefinition[];
};

export type PhotonAppModule = {
	name?: string;
	packagedDocuments?: {
		documents?: PhotonDocumentsMap;
		accountDocument?: PhotonDocument | null;
	};
	services?: PhotonAppModuleServiceMap;
	client?: PhotonAppClientModuleConfig;
	server?: PhotonAppServerModuleConfig;
	profileSources?: PhotonSdkProfileSources;
	profileTreeResolvers?: readonly PhotonSdkProfileTreeResolver[];
	/**
	 * Slot declarations contributed by this module. Slots are open-registry:
	 * any module may declare a slot, and any other module may register
	 * contributions into it. Duplicate slot ids across modules cause a
	 * composition-time error.
	 */
	slots?: readonly PhotonSlot[];
	/**
	 * Site-frame contributions registered by this module. Each contribution
	 * targets a slot (declared either by this module or another). Duplicate
	 * contribution ids cause a composition-time error; a contribution
	 * targeting an undeclared slot also fails composition.
	 */
	siteFrameContributions?: readonly PhotonAnySiteFrameContribution[];
	/**
	 * Versioned-state runtime modules contributed by this module. Concrete
	 * packages own labels, commands and visual diff renderers through this
	 * extension point; the host only composes modules.
	 */
	versionedState?: readonly PhotonVersionedStateDefinition[];
};

export const createPhotonAppModule = <TModule extends PhotonAppModule>(
	module: TModule,
) => module;

export const createPhotonSourceIdProfileTreeResolver = (
	sourceIds: readonly string[],
	createTree: PhotonSdkStarterProfileTreeFactory,
): PhotonSdkProfileTreeResolver => ({
	match: (source) =>
		(source.type === "preset" || source.type === "template") &&
		source.sourceId !== undefined &&
		sourceIds.includes(source.sourceId),
	createTree,
});

export const DEFAULT_PHOTON_APP_QUERY_KEYS = {
	mode: "mode",
	contentLocale: "contentLocale",
	profile: "photonProfile",
	branch: "photonBranch",
	revision: "photonRevision",
} as const;

export const DEFAULT_PHOTON_APP_CONFIG: Omit<
	ResolvedPhotonAppConfig,
	| "modules"
	| "profileSources"
	| "profileTreeResolvers"
	| "createProfileTree"
	| "slots"
	| "siteFrameContributions"
	| "slotRegistry"
	| "siteFrameContributionRegistry"
	| "versionedState"
> = {
	routes: {
		adminPathPrefix: "/photon-admin",
		adminAliases: [],
		queryKeys: DEFAULT_PHOTON_APP_QUERY_KEYS,
	},
	api: {
		photonPrefix: "/photon/v1",
		profilesPrefix: "/photon-profiles/v1",
		uploadsPrefix: "/temporary-uploads/v1",
	},
	i18n: {
		// Sites are expected to declare their own locales via PhotonAppConfig.i18n.
		// Defaulting to a binary `en|ru` previously forced a Russian fallback into
		// every consumer; sites that genuinely run only English should opt in.
		routeLocales: [],
		defaultRouteLocale: "en",
		interfaceLocales: [],
		defaultInterfaceLocale: "en",
		messages: {},
	},
	services: {},
	packagedDocuments: {},
};

const normalizePathPrefix = (pathPrefix: string | undefined, fallback: string) => {
	const normalized = pathPrefix?.trim().replace(/\/+$/u, "");

	return normalized?.startsWith("/") ? normalized : fallback;
};

const normalizeLocaleOption = (
	locale: PhotonAppLocaleOption,
): { code: string; label: string } =>
	typeof locale === "string"
		? {
				code: locale,
				label: locale.toUpperCase(),
			}
		: {
				code: locale.code,
				label: locale.label,
			};

export const resolvePhotonAppConfig = (
	config: PhotonAppConfig = {},
): ResolvedPhotonAppConfig => {
	const modules = [...(config.modules ?? [])];
	const slots: PhotonSlot[] = [
		// Core slots are auto-seeded so kits and packages don't need to
		// re-declare them. Slot ids are globally unique, so a kit that
		// re-declares e.g. `header.actions` will fail composition with a
		// `PhotonSlotConflictError` — which is the correct signal.
		...photonCoreSiteFrameSlots,
		...(config.modules?.flatMap((module) => module.slots ?? []) ?? []),
		...(config.slots ?? []),
	];
	const siteFrameContributions: PhotonAnySiteFrameContribution[] = [
		...(config.modules?.flatMap(
			(module) => module.siteFrameContributions ?? [],
		) ?? []),
		...(config.siteFrameContributions ?? []),
	];
	const versionedState: PhotonVersionedStateDefinition[] = [
		...(config.modules?.flatMap((module) => module.versionedState ?? []) ?? []),
		...(config.versionedState ?? []),
	];
	const slotRegistry = createPhotonSlotRegistry(slots);
	const siteFrameContributionRegistry =
		createPhotonSiteFrameContributionRegistry(
			siteFrameContributions,
			slotRegistry,
		);
	const moduleDocuments = config.modules?.reduce<PhotonDocumentsMap>(
		(documents, module) => ({
			...documents,
			...(module.packagedDocuments?.documents ?? {}),
		}),
		{},
	);
	const moduleAccountDocument = [...(config.modules ?? [])]
		.reverse()
		.find((module) => module.packagedDocuments?.accountDocument !== undefined)
		?.packagedDocuments?.accountDocument;
	const profileSourcePresets = [
		...(config.modules?.flatMap((module) => module.profileSources?.presets ?? []) ??
			[]),
		...(config.profileSources?.presets ?? []),
	];
	const profileSourceTemplates = [
		...(config.modules?.flatMap((module) => module.profileSources?.templates ?? []) ??
			[]),
		...(config.profileSources?.templates ?? []),
	];
	const routeLocales = [
		...(config.i18n?.routeLocales ??
			DEFAULT_PHOTON_APP_CONFIG.i18n.routeLocales),
	];
	const defaultRouteLocale =
		config.i18n?.defaultRouteLocale ??
		routeLocales[0] ??
		DEFAULT_PHOTON_APP_CONFIG.i18n.defaultRouteLocale;
	const interfaceLocales = (
		config.i18n?.interfaceLocales ??
		DEFAULT_PHOTON_APP_CONFIG.i18n.interfaceLocales
	).map(normalizeLocaleOption);
	const defaultInterfaceLocale =
		config.i18n?.defaultInterfaceLocale ??
		interfaceLocales[0]?.code ??
		DEFAULT_PHOTON_APP_CONFIG.i18n.defaultInterfaceLocale;

	return {
		routes: {
			adminPathPrefix: normalizePathPrefix(
				config.routes?.adminPathPrefix,
				DEFAULT_PHOTON_APP_CONFIG.routes.adminPathPrefix,
			),
			adminAliases: [
				...(config.routes?.adminAliases ??
					DEFAULT_PHOTON_APP_CONFIG.routes.adminAliases),
			],
			queryKeys: {
				...DEFAULT_PHOTON_APP_QUERY_KEYS,
				...(config.routes?.queryKeys ?? {}),
			},
		},
		api: {
			...DEFAULT_PHOTON_APP_CONFIG.api,
			...(config.api ?? {}),
		},
		i18n: {
			routeLocales,
			defaultRouteLocale,
			interfaceLocales,
			defaultInterfaceLocale,
			messages: {
				...DEFAULT_PHOTON_APP_CONFIG.i18n.messages,
				...(config.i18n?.messages ?? {}),
			},
			...(config.i18n?.messagesLoader
				? { messagesLoader: config.i18n.messagesLoader }
				: {}),
			...(config.i18n?.createI18n
				? { createI18n: config.i18n.createI18n }
				: {}),
			...(config.i18n?.createPublicI18n
				? { createPublicI18n: config.i18n.createPublicI18n }
				: {}),
		},
		services: {
			...DEFAULT_PHOTON_APP_CONFIG.services,
			...(config.services ?? {}),
		},
		modules,
		packagedDocuments: {
			...(moduleDocuments ? { documents: moduleDocuments } : {}),
			...(config.packagedDocuments?.documents
				? {
						documents: {
							...(moduleDocuments ?? {}),
							...config.packagedDocuments.documents,
						},
					}
				: {}),
			...(config.packagedDocuments?.accountDocument !== undefined
				? { accountDocument: config.packagedDocuments.accountDocument }
				: moduleAccountDocument !== undefined
					? { accountDocument: moduleAccountDocument }
					: {}),
		},
		profileTreeResolvers: [
			...(config.modules?.flatMap((module) => module.profileTreeResolvers ?? []) ??
				[]),
			...(config.profileTreeResolvers ?? []),
		],
		...((profileSourcePresets.length > 0 || profileSourceTemplates.length > 0)
			? {
					profileSources: {
						presets: profileSourcePresets,
						templates: profileSourceTemplates,
					},
				}
			: {}),
		...(config.createProfileTree
			? { createProfileTree: config.createProfileTree }
			: {}),
		slots,
		siteFrameContributions,
		slotRegistry,
		siteFrameContributionRegistry,
		versionedState,
	};
};

export const toPhotonNavigationConfig = (
	config: ResolvedPhotonAppConfig,
): PhotonNavigationConfig => ({
	adminPathPrefix: config.routes.adminPathPrefix,
	queryKeys: config.routes.queryKeys,
});
