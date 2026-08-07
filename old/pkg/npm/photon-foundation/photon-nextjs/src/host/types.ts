import type {
	PhotonMode,
	PhotonResolvedPage,
	PhotonSearchHighlight,
	PhotonStudioUiState,
} from "@init/photon";
import type { ReactNode } from "react";

export type PhotonHostWorkspaceSelection = {
	profileId: string;
	branch: string;
	revisionId?: null | string;
};

export type PhotonHostWorkspaceDescriptor = {
	ref: PhotonHostWorkspaceSelection & {
		readonly?: boolean;
	};
	headRevisionId?: null | string;
	profileName?: null | string;
	branchLabel?: null | string;
	revisionLabel?: null | string;
	readonlyReason?:
		| "revision"
		| "branch-lock"
		| "permission"
		| "policy"
		| "unknown"
		| null;
};

export type PhotonHostWorkspaceDashboard = {
	workspace?: PhotonHostWorkspaceDescriptor | null;
	activeWorkspace?: PhotonHostWorkspaceDescriptor | null;
	revision?: {
		id?: null | string;
	} | null;
	capabilities?: {
		isReadonlyRevision?: boolean;
	} | null;
	branchPolicy?: {
		isLocked?: boolean;
		isMainBranch?: boolean;
		directWritePolicy?: string | null;
	} | null;
} | null;

export type PhotonHostInterfaceLocale = string;

export type PhotonHostNavigationTarget = {
	href: string | { pathname: string; query: Record<string, string> };
	locale: string;
};

export type PhotonHostNavigationHref =
	PhotonHostNavigationTarget["href"];

export type PhotonHostRouter = {
	push: (
		href: PhotonHostNavigationHref,
		options: { locale: string },
	) => void;
	replace: (
		href: PhotonHostNavigationHref,
		options: { locale: string },
	) => void;
	refresh: () => void;
};

export type PhotonHostPageProps<
	I18nValue,
	WorkspaceDashboard extends
		PhotonHostWorkspaceDashboard = PhotonHostWorkspaceDashboard,
	WorkspacePanel = unknown,
	WorkspaceActions = unknown,
> = {
	initialPage: PhotonResolvedPage;
	initialWorkspaceDashboard: WorkspaceDashboard;
	initialRequestedSelection: null | Partial<PhotonHostWorkspaceSelection>;
	initialSearchSnapshot?: string;
	initialStudioUiState?: PhotonStudioUiState | null;
	initialMode: PhotonMode;
	currentPath: string;
	routeLocale: string;
	contentLocale: string;
	adminPathPrefix?: string;
	access: {
		canManage: boolean;
		isDemoAccess: boolean;
	};
	auth: {
		userEmail: string | null;
		onRefreshSession: () => Promise<void>;
		onLogout: (options?: { redirectTo?: string | null }) => Promise<void>;
		renderDialog: (input: {
			open: boolean;
			onOpenChange: (open: boolean) => void;
			onSuccess: () => Promise<void>;
		}) => ReactNode;
	};
	services: {
		resolvePage: (
			path: string,
			input: {
				locale: string;
				workspace?: PhotonHostWorkspaceSelection;
			},
		) => Promise<PhotonResolvedPage>;
		resolveDashboard: (
			selection?: null | Partial<PhotonHostWorkspaceSelection>,
		) => Promise<NonNullable<WorkspaceDashboard>>;
		setRequestLocale: (locale: string) => void;
	};
	router: PhotonHostRouter;
	interfaceLocaleOptions?: readonly { code: string; label: string }[];
	renderChrome: (input: {
		dashboard: WorkspaceDashboard;
		selection: null | PhotonHostWorkspaceSelection;
		readonlyLabel: string | null;
		interfaceLocale: PhotonHostInterfaceLocale;
		interfaceLocaleOptions: Array<{
			code: PhotonHostInterfaceLocale;
			label: string;
		}>;
		onInterfaceLocaleChange: (
			locale: PhotonHostInterfaceLocale,
		) => void;
		panel: WorkspacePanel;
		workspaceActions: WorkspaceActions;
	}) => ReactNode;
	renderStudio: (input: {
		navigationSnapshotKey: string;
		page: PhotonResolvedPage;
		liveMode: PhotonMode;
		currentSelection: null | PhotonHostWorkspaceSelection;
		currentWorkspace: null | PhotonHostWorkspaceDescriptor;
		workspaceDashboard: WorkspaceDashboard;
		currentHeadRevisionId: null | string;
		initialSearchSnapshot: string;
		browserPreferenceScopeKey: string;
		initialUiState?: PhotonStudioUiState | null;
		readonlyLabel: string | null;
		draftStorageKey: string;
		activeSearchHighlight: null | PhotonSearchHighlight;
		interfaceLocale: PhotonHostInterfaceLocale;
		interfaceLocaleOptions: Array<{
			code: PhotonHostInterfaceLocale;
			label: string;
		}>;
		onInterfaceLocaleChange: (
			locale: PhotonHostInterfaceLocale,
		) => void;
		workspaceActions: WorkspaceActions;
		workspaceControl?: {
			isOpen: boolean;
			onToggle: () => void;
			shortcutLabel?: string;
		};
		onRequestAuth: () => void;
		onModeChange: (mode: PhotonMode) => void;
		onContentLocaleChange: (locale: string) => void;
		onOpenPage: (
			page: PhotonResolvedPage["page"],
			context: { mode: PhotonMode },
		) => void;
		onNavigateToRoute: (route: string) => void;
		onRefresh: () => void;
		i18n: I18nValue;
	}) => ReactNode;
	createI18n: (input: {
		routeLocale: string;
		contentLocale: string;
		interfaceLocale: PhotonHostInterfaceLocale;
		site: PhotonResolvedPage["site"];
		interfaceLocales: Array<{
			code: PhotonHostInterfaceLocale;
			label: string;
		}>;
	}) => I18nValue;
	storage: {
		autosaveKey: string;
		interfaceLocaleKey: string;
		createDraftStorageKey: (input: {
			currentPath: string;
			contentLocale: string;
			selection: null | PhotonHostWorkspaceSelection;
			currentHeadRevisionId: null | string;
		}) => string;
	};
	queryKeys?: {
		contentLocale: string;
		profile: string;
		branch: string;
		revision: string;
	};
	supportedRouteLocales: readonly string[];
	useWorkspacePanel: (input: {
		canManage: boolean;
		hasDashboard: boolean;
	}) => WorkspacePanel;
	useWorkspaceActions: (input: {
		contentLocale: string;
		currentSelection: null | PhotonHostWorkspaceSelection;
		workspaceDashboard: WorkspaceDashboard;
		setWorkspaceDashboard: (dashboard: WorkspaceDashboard) => void;
		updateWorkspaceSelection: (
			selection: PhotonHostWorkspaceSelection,
		) => void | Promise<void>;
		refreshWorkspaceDashboard: (
			selection?: null | Partial<PhotonHostWorkspaceSelection>,
		) => Promise<WorkspaceDashboard>;
	}) => WorkspaceActions;
	useShortcuts?: (input: {
		enabled: boolean;
		onToggleWorkspace: () => void;
		onModeChange: (mode: PhotonMode) => void;
	}) => void;
};
