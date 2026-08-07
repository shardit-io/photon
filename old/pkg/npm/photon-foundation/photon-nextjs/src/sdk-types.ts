import type {
	PhotonAccountTabExtension,
	PhotonDocument,
	PhotonI18nValue,
	PhotonInteractionActionDefinition,
	PhotonInteractionActionPresentation,
	PhotonInteractionGuardDefinition,
	PhotonInteractionGuardEvaluatorMap,
	PhotonInteractionSurfaceDefinition,
	PhotonInteractionSurfaceRendererMap,
	PhotonLinkComponentProps,
	PhotonLinkFactory,
	PhotonNavigationConfig,
	PhotonPrefetchHandler,
	PhotonPageCatalogItem,
	PhotonPageSettings,
	PhotonResolvedPage,
	PhotonResources,
	PhotonSearchHighlight,
	PhotonSite,
	PhotonSiteFrameContributionRegistry,
	PhotonSiteFrameExtension,
	PhotonStudioUiState,
	PhotonVersionedStateDefinition,
} from "@init/photon";
import type { ReactNode } from "react";
import type {
	PhotonPageService,
	PhotonRequestLocaleSetter,
} from "./api/photon.service";
import type {
	PhotonWorkspaceDashboard,
	PhotonWorkspaceSelection,
	PhotonWorkspaceService,
} from "./api/photon-workspace.service";
import type {
	PhotonHostNavigationHref,
	PhotonHostPageProps,
	PhotonHostRouter,
	PhotonHostWorkspaceDescriptor,
	PhotonHostWorkspaceSelection,
} from "./host/types";
import type { PhotonVersionedStateTransport } from "./versioned-state";

export type PhotonSdkAccess = {
	canManage: boolean;
	isDemoAccess: boolean;
};

export type PhotonSdkAuth = {
	userEmail: string | null;
	onRefreshSession: () => Promise<void>;
	onLogout: (options?: { redirectTo?: string | null }) => Promise<void>;
	renderDialog: (input: {
		open: boolean;
		onOpenChange: (open: boolean) => void;
		onSuccess: () => Promise<void>;
	}) => ReactNode;
};

export type PhotonSdkProfileStarterSource =
	| { type: "blank" }
	| {
			type: "preset";
			sourceId?: string;
	  }
	| {
			type: "template";
			sourceId?: string;
	  };

export type PhotonSdkStarterProfileTreeFactory = (
	locale: string,
	source: PhotonSdkProfileStarterSource,
) => Record<string, unknown>;

export type PhotonSdkProfileTreeResolver = {
	match: (source: PhotonSdkProfileStarterSource) => boolean;
	createTree: PhotonSdkStarterProfileTreeFactory;
};

export type PhotonSdkProfileStarterPresetOption = {
	id: string;
	label: string;
	description?: string;
};

export type PhotonSdkDesignTemplateOption = {
	id: string;
	label: string;
	description?: string;
	sourcePresetId?: string;
	previewRoute?: string;
};

export type PhotonSdkProfileSources = {
	presets?: readonly PhotonSdkProfileStarterPresetOption[];
	templates?: readonly PhotonSdkDesignTemplateOption[];
};

export type PhotonSdkStudioConfig<
	I18nValue extends PhotonI18nValue = PhotonI18nValue,
> = {
	registry: unknown;
	siteFrameExtensions?: PhotonSiteFrameExtension[];
	siteFrameContributionRegistry?: PhotonSiteFrameContributionRegistry;
	accountTabs?: PhotonAccountTabExtension[];
	interactionSurfaces?: PhotonInteractionSurfaceDefinition[];
	interactionActions?: PhotonInteractionActionDefinition[];
	interactionGuards?: PhotonInteractionGuardDefinition[];
	interactionGuardEvaluators?: PhotonInteractionGuardEvaluatorMap;
	interactionSurfaceRenderers?: PhotonInteractionSurfaceRendererMap;
	versionedState?: PhotonVersionedStateDefinition[];
	versionedStateTransport?: PhotonVersionedStateTransport;
	requestAuthAction?: PhotonInteractionActionPresentation;
	linkComponent: (props: PhotonLinkComponentProps) => ReactNode;
	linkFactory?: PhotonLinkFactory;
	prefetch?: PhotonPrefetchHandler;
	createI18n: PhotonHostPageProps<
		I18nValue,
		PhotonWorkspaceDashboard,
		unknown,
		unknown
	>["createI18n"];
};

export type PhotonSdkQueryKeys = {
	contentLocale: string;
	profile: string;
	branch: string;
	revision: string;
};

export type PhotonSdkStorage = {
	autosaveKey: string;
	interfaceLocaleKey: string;
	createDraftStorageKey: (input: {
		currentPath: string;
		contentLocale: string;
		selection: null | PhotonHostWorkspaceSelection;
		currentHeadRevisionId: null | string;
	}) => string;
};

export type PhotonSdkNavigationConfig = PhotonNavigationConfig;

export type PhotonSdkHostConfig<
	I18nValue extends PhotonI18nValue = PhotonI18nValue,
> = {
	auth: PhotonSdkAuth;
	access: PhotonSdkAccess;
	router: PhotonHostRouter;
	services: {
		pageService: PhotonPageService;
		workspaceService: PhotonWorkspaceService;
		setRequestLocale: PhotonRequestLocaleSetter;
	};
	studio: PhotonSdkStudioConfig<I18nValue>;
	storage?: PhotonSdkStorage;
	queryKeys?: PhotonSdkQueryKeys;
	navigation?: PhotonSdkNavigationConfig;
	supportedRouteLocales: readonly string[];
	createProfileTree: PhotonSdkStarterProfileTreeFactory;
	profileSources?: PhotonSdkProfileSources;
};

export type PhotonSdkPageProps<
	I18nValue extends PhotonI18nValue = PhotonI18nValue,
> = PhotonSdkHostConfig<I18nValue> & {
	initialPage: PhotonResolvedPage;
	initialWorkspaceDashboard: null | PhotonWorkspaceDashboard;
	initialRequestedSelection: null | Partial<PhotonWorkspaceSelection>;
	initialSearchSnapshot?: string;
	initialStudioUiState?: PhotonStudioUiState | null;
	initialMode: "preview" | "content" | "builder";
	currentPath: string;
	routeLocale: string;
	contentLocale: string;
	interfaceLocaleOptions?: readonly { code: string; label: string }[];
};

export type PhotonSdkServerContext = {
	contentLocale: string;
	currentPath: string;
	resolvedPath: string;
	resolvedPage: null | PhotonResolvedPage;
};

export type PhotonSdkMetadataBuilder = (input: {
	pathname: string;
	resolvedPage: null | PhotonResolvedPage;
	locale: string;
}) => Promise<unknown>;

export type PhotonSdkRouteResolution = {
	requestedPath: string;
	resolvedPath: string;
	resolvedPage: null | PhotonResolvedPage;
};

export type PhotonSdkResolvedSavePayload = {
	pageKey: string;
	path: string;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	workspace: PhotonWorkspaceSelection;
	expectedHeadRevisionId: string;
	commitMessage?: string;
	saveMode?: "autosave" | "manual";
};

export type PhotonSdkResolvedCreatePagePayload = {
	name: string;
	route: string;
	document?: PhotonDocument;
	pageSettings?: PhotonPageSettings;
	site?: PhotonSite;
	workspace: PhotonWorkspaceSelection;
	expectedHeadRevisionId: string;
	commitMessage?: string;
	saveMode?: "autosave" | "manual";
};

export type PhotonSdkNavigateToPage = (
	method: "push" | "replace",
	route: string,
	mode: "preview" | "content" | "builder",
	options?: {
		baseSearchParams?: URLSearchParams;
		locale?: string;
		selection?: PhotonHostWorkspaceSelection;
	},
) => void;

export type PhotonSdkOpenPage = (
	page: PhotonPageCatalogItem,
	context: { mode: "preview" | "content" | "builder" },
) => void;

export type PhotonSdkActiveSearchHighlight =
	null | PhotonSearchHighlight;

export type PhotonSdkCurrentWorkspace =
	null | PhotonHostWorkspaceDescriptor;

export type PhotonSdkNavigationHref = PhotonHostNavigationHref;
