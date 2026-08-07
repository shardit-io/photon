import type { ReactNode } from "react";
import type { PhotonSiteFrameContributionRegistry } from "../helpers/contributions";
import type {
	PhotonAccountTabExtension,
	PhotonBranchPolicyState,
	PhotonDocument,
	PhotonField,
	PhotonI18nValue,
	PhotonInteractionActionDefinition,
	PhotonInteractionActionPresentation,
	PhotonInteractionGuardDefinition,
	PhotonInteractionGuardEvaluatorMap,
	PhotonInteractionSurfaceDefinition,
	PhotonInteractionSurfaceRendererMap,
	PhotonComponentLibraryUsageProvider,
	PhotonLinkComponent,
	PhotonLinkFactory,
	PhotonMediaUploadHandler,
	PhotonMergePreview,
	PhotonMode,
	PhotonNavigateHandler,
	PhotonPageCatalogItem,
	PhotonPageSettings,
	PhotonPageSettingsPanelDefinition,
	PhotonPrefetchHandler,
	PhotonRegistry,
	PhotonResources,
	PhotonRevisionDescriptor,
	PhotonSearchHandler,
	PhotonSearchHighlight,
	PhotonSite,
	PhotonSiteFrameExtension,
	PhotonSiteSettingsPanelDefinition,
	PhotonStudioUiState,
	PhotonWorkspaceCapabilities,
	PhotonWorkspaceDescriptor,
} from "../types";

export type InsertTarget = {
	listId: string;
	index: number;
};

export type PhotonStudioSaveReason = "manual" | "autosave";

export type PhotonStudioPresenceActor = {
	id: string;
	type: string;
	label: string;
	sessionId?: string;
};

export type PhotonStudioPresenceTargetKind =
	| "block"
	| "field"
	| "page"
	| "site"
	| "custom";

export type PhotonStudioPresenceTarget = {
	kind: PhotonStudioPresenceTargetKind;
	label: string;
	blockId?: string | null;
	fieldPath?: string | null;
	path?: string | null;
};

export type PhotonStudioPresenceCursor = {
	target: PhotonStudioPresenceTarget;
	updatedAt?: string | null;
};

export type PhotonStudioPresenceParticipant = {
	sessionId: string;
	actor: PhotonStudioPresenceActor;
	editingTarget?: string | null;
	target?: PhotonStudioPresenceTarget | null;
	cursor?: PhotonStudioPresenceCursor | null;
	status?: "online" | "offline";
	isSelf?: boolean;
	joinedAt?: string | null;
	lastSeenAt?: string | null;
};

export type PhotonStudioPresenceTransportPayload = {
	action: "connect" | "heartbeat" | "disconnect";
	sessionId: string;
	sessionToken: string;
	editingTarget?: string | null;
	target?: PhotonStudioPresenceTarget | null;
	cursor?: PhotonStudioPresenceCursor | null;
};

export type PhotonStudioPresenceTransport = (
	payload: PhotonStudioPresenceTransportPayload,
) => Promise<
	| {
			participants?: PhotonStudioPresenceParticipant[];
	  }
	| null
	| void
>;

export type PhotonStudioMetadataBaseline = {
	documentId: string;
	expectedAggregateVersion: number;
	expectedHeadRevisionId: string | null;
	lastRecordedEventId?: string | null;
	/** Branch scope key for profile-workspace pages; null in the default workspace. */
	scopeId?: string | null;
	/** Whether a server-side branch draft is currently staged for this scope. */
	hasServerDraft?: boolean;
	/**
	 * Whether the draft/publish/restore lifecycle is safe on this document. False
	 * for profile-workspace shadow pages (a metadata-only mirror — the body still
	 * lives in the tree), so the studio surfaces their history read-only until the
	 * body reconcile lands.
	 */
	writable?: boolean;
	/**
	 * Whether the studio may attach the live canvas BODY to a server/branch draft
	 * (the body PRODUCER). True only when the per-draft body machinery is enabled
	 * (es_draft_body) on an ES page path; false (default) keeps drafts metadata-only
	 * so the controller never rejects an unexpected body snapshot.
	 */
	draftBody?: boolean;
};

export type PhotonStudioCollaborationConfig = {
	provider: {
		kind: "broadcast-channel";
		room: string;
		token: string;
		rejoinPolicy: "session-authoritative-lww";
	};
	body: {
		documentId: string;
		bodyAggregateId: string;
		locale: string;
		countedEventAggregate: "document_body";
	};
	presence: {
		self: PhotonStudioPresenceActor;
		initialParticipants: PhotonStudioPresenceParticipant[];
		offlineAfterMs: number;
		showEditingTarget: boolean;
	};
	presenceEndpoint?: string;
	presenceTransport?: PhotonStudioPresenceTransport;
};

export type PhotonDocumentBodySnapshot = {
	locale: string;
	temporaryUploadId: string;
};

export type PhotonStudioSavePayload = {
	workspace?: PhotonWorkspaceDescriptor;
	expectedAggregateVersion: number | null;
	expectedHeadRevisionId: string | null;
	commitMessage?: string | null;
	saveMode: PhotonStudioSaveReason;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	bodySnapshot?: PhotonDocumentBodySnapshot;
};

export type PhotonStudioSaveResult = {
	workspace?: PhotonWorkspaceDescriptor;
	expectedHeadRevisionId: string | null;
	metadataBaseline?: PhotonStudioMetadataBaseline | null;
	collaboration?: PhotonStudioCollaborationConfig | null;
	commitMessage?: string | null;
	saveMode: PhotonStudioSaveReason;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	bodySnapshot?: PhotonDocumentBodySnapshot;
};

export type PhotonStudioSiteSettingChangeContext =
	PhotonStudioSavePayload & {
		currentPage: PhotonPageCatalogItem | null;
	};

export type PhotonStudioProps = {
	initialDocument: PhotonDocument;
	initialResources?: PhotonResources;
	initialPageSettings?: PhotonPageSettings;
	initialSite?: PhotonSite;
	registry: PhotonRegistry;
	workspace?: PhotonWorkspaceDescriptor;
	capabilities?: Partial<PhotonWorkspaceCapabilities>;
	collaboration?: PhotonStudioCollaborationConfig;
	metadataBaseline?: PhotonStudioMetadataBaseline;
	history?: PhotonRevisionDescriptor[];
	branchPolicy?: PhotonBranchPolicyState;
	mergePreview?: PhotonMergePreview | null;
	canManage: boolean;
	isDemoAccess?: boolean;
	userEmail?: string | null;
	initialMode?: PhotonMode;
	draftStorageKey: string;
	autosaveStorageKey: string;
	currentPage?: PhotonPageCatalogItem | null;
	pages?: PhotonPageCatalogItem[];
	onRequestAuth?: () => void;
	requestAuthAction?: PhotonInteractionActionPresentation;
	onLogout?: () => void | Promise<void>;
	onContentLocaleChange?: (locale: string) => void | Promise<void>;
	onInterfaceLocaleChange?: (locale: string) => void | Promise<void>;
	onModeChange?: (mode: PhotonMode) => void | Promise<void>;
	onSiteSettingChange?: (
		path: string,
		value: unknown,
		context: PhotonStudioSiteSettingChangeContext,
	) => PhotonStudioSavePayload | void;
	onSaveDocument?: (
		payload: PhotonStudioSavePayload,
		context: {
			reason: PhotonStudioSaveReason;
			workspace: PhotonWorkspaceDescriptor;
			capabilities: PhotonWorkspaceCapabilities;
		},
	) => Promise<PhotonStudioSaveResult | undefined>;
	onOpenPage?: (
		page: PhotonPageCatalogItem,
		context: { mode: PhotonMode },
	) => void | Promise<void>;
	onCreatePage?: (
		input: {
			name: string;
			route: string;
			duplicateCurrent: boolean;
			bodySnapshot?: PhotonDocumentBodySnapshot;
		},
		context: {
			mode: PhotonMode;
			document: PhotonDocument;
			resources: PhotonResources;
			pageSettings: PhotonPageSettings;
			site: PhotonSite;
			currentPage: PhotonPageCatalogItem | null;
		},
	) => void | Promise<void>;
	documentBodyUploadUrl?: string;
	documentBodyUploadHeaders?: HeadersInit;
	onUploadMedia?: PhotonMediaUploadHandler;
	onSearch?: PhotonSearchHandler;
	navigate?: PhotonNavigateHandler;
	prefetch?: PhotonPrefetchHandler;
	activeSearchHighlight?: PhotonSearchHighlight | null;
	linkComponent?: PhotonLinkComponent;
	linkFactory?: PhotonLinkFactory;
	siteFrameExtensions?: PhotonSiteFrameExtension[];
	siteFrameContributionRegistry?: PhotonSiteFrameContributionRegistry;
	accountTabs?: PhotonAccountTabExtension[];
	interactionSurfaces?: PhotonInteractionSurfaceDefinition[];
	interactionActions?: PhotonInteractionActionDefinition[];
	interactionGuards?: PhotonInteractionGuardDefinition[];
	interactionGuardEvaluators?: PhotonInteractionGuardEvaluatorMap;
	interactionSurfaceRenderers?: PhotonInteractionSurfaceRendererMap;
	componentLibraryUsageProvider?: PhotonComponentLibraryUsageProvider;
	i18n?: PhotonI18nValue | null;
	hydrateModePreference?: boolean;
	initialSearchSnapshot?: string;
	initialUiState?: PhotonStudioUiState | null;
	browserPreferenceScopeKey?: string;
	showInterfaceLocaleControl?: boolean;
	workspaceControl?: {
		isOpen: boolean;
		onToggle: () => void;
		shortcutLabel?: string;
	};
	siteSettingsSubtabs?: SiteSettingsSubtabDefinition[];
	title?: string;
	description?: string;
	renderContentNotice?: ReactNode;
};

export type InspectorGroups = Record<string, PhotonField[]>;

export type InspectorDefinitionMeta = {
	label: string;
	labelKey?: string;
	description: string;
	descriptionKey?: string;
	module: string;
	category: string;
	fieldCount: number;
};

export type PaletteDefinition = ReturnType<
	PhotonRegistry["getPaletteBlocks"]
>[number] & {
	family: string;
	group: string;
	package: string;
};

export type PaletteFamilyGroup = {
	family: string;
	packageOptions: string[];
	groups: Array<{
		group: string;
		definitions: PaletteDefinition[];
	}>;
};

export type PageSettingsPanelDefinition =
	PhotonPageSettingsPanelDefinition;
export type SiteSettingsPanelDefinition =
	PhotonSiteSettingsPanelDefinition;
export type SiteSettingsSubtabDefinition = {
	key: string;
	label: string;
	description?: string;
	component: () => ReactNode;
};
