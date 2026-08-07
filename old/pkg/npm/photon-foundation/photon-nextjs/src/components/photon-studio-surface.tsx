"use client";

import type {
	PhotonAccountTabExtension,
	PhotonComponentLibraryUsageProvider,
	PhotonInteractionActionDefinition,
	PhotonInteractionActionPresentation,
	PhotonInteractionGuardDefinition,
	PhotonInteractionGuardEvaluatorMap,
	PhotonInteractionSurfaceDefinition,
	PhotonInteractionSurfaceRendererMap,
	PhotonLinkComponentProps,
	PhotonLinkFactory,
	PhotonNavigationConfig,
	PhotonPageCatalogItem,
	PhotonPrefetchHandler,
	PhotonResolvedPage,
	PhotonSearchHighlight,
	PhotonSiteFrameContributionRegistry,
	PhotonSiteFrameExtension,
	PhotonStudioPresenceParticipant,
	PhotonStudioUiState,
	PhotonVersionedStateDefinition,
	PhotonWorkspaceDescriptor,
} from "@init/photon";
import { composePhotonSurfaceDocument } from "@init/photon";
import { collectPhotonComponentLibraryUsages } from "@init/photon";
import { PhotonStudio } from "@init/photon/client";
import {
	PhotonProvider as PhotonPublicProvider,
	PhotonSiteSearchSurfaceRenderer,
} from "@init/photon/public";
import { coerceInterfaceLocale } from "@init/photon/shared";
import { type JSX, useCallback, useEffect, useMemo, useRef } from "react";
import { toast } from "sonner";
import type { PhotonPageService } from "../api/photon.service";
import type {
	PhotonWorkspaceDashboard,
	PhotonWorkspaceSelection,
} from "../api/photon-workspace.models";
import type { PhotonWorkspaceService } from "../api/photon-workspace.service";
import { PHOTON_AUTOSAVE_STORAGE_KEY } from "../constants";
import {
	clonePhotonSdkValue,
	resolvePhotonSdkShellSafeDocument,
} from "../helpers/page-helpers";
import type { PhotonHostWorkspaceDescriptor } from "../host/types";
import type { PhotonSdkProfileSources } from "../sdk-types";
import {
	PhotonVersionedStateStudioPanel,
	type PhotonVersionedStateTransport,
} from "../versioned-state";
import { PhotonWorkspaceContent } from "./photon-workspace-content";
import type { PhotonWorkspaceActions } from "./use-photon-workspace-actions";

type PhotonStudioSurfaceProps = {
	navigationSnapshotKey: string;
	page: PhotonResolvedPage;
	canManage: boolean;
	isDemoAccess: boolean;
	userEmail: null | string;
	liveMode: "preview" | "content" | "builder";
	currentWorkspace: null | PhotonHostWorkspaceDescriptor;
	workspaceDashboard: null | PhotonWorkspaceDashboard;
	draftStorageKey: string;
	initialSearchSnapshot: string;
	browserPreferenceScopeKey: string;
	initialUiState?: PhotonStudioUiState | null;
	currentPath: string;
	contentLocale: string;
	currentSelection: null | PhotonWorkspaceSelection;
	currentHeadRevisionId: null | string;
	readonlyLabel: null | string;
	i18n: Parameters<typeof PhotonStudio>[0]["i18n"];
	linkComponent: Parameters<typeof PhotonStudio>[0]["linkComponent"];
	linkFactory?: PhotonLinkFactory;
	prefetch?: PhotonPrefetchHandler;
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
	queryKeys: {
		mode?: string;
		profile: string;
		branch: string;
		revision: string;
	};
	navigation?: PhotonNavigationConfig;
	activeSearchHighlight: null | PhotonSearchHighlight;
	interfaceLocale: string;
	interfaceLocaleOptions: Array<{ code: string; label: string }>;
	profileSources?: PhotonSdkProfileSources;
	onInterfaceLocaleChange: (locale: string) => void;
	workspaceActions: PhotonWorkspaceActions;
	workspaceControl?: {
		isOpen: boolean;
		onToggle: () => void;
		shortcutLabel?: string;
	};
	onRequestAuth: () => void;
	requestAuthAction?: PhotonInteractionActionPresentation;
	onLogout: () => void;
	onModeChange: (mode: "preview" | "content" | "builder") => void;
	onContentLocaleChange: (locale: string) => void;
	onOpenPage: (
		page: PhotonPageCatalogItem,
		context: { mode: "preview" | "content" | "builder" },
	) => void;
	onNavigateToRoute: (route: string) => void;
	onRefresh: () => void;
	pageService: PhotonPageService;
	workspaceService: PhotonWorkspaceService;
	registry: unknown;
};

const toStudioWorkspace = (
	workspace: null | PhotonHostWorkspaceDescriptor,
): PhotonWorkspaceDescriptor | undefined =>
	workspace
		? {
				...workspace,
				ref: {
					profileId: workspace.ref.profileId,
					branch: workspace.ref.branch,
					...(workspace.ref.revisionId
						? { revisionId: workspace.ref.revisionId }
						: {}),
					readonly: workspace.ref.readonly,
				},
			}
		: undefined;

const PhotonStudioWithSiteSubtabs = PhotonStudio as unknown as (
	props: Parameters<typeof PhotonStudio>[0] & {
		siteSettingsSubtabs?: Array<{
			key: string;
			label: string;
			description?: string;
			component: () => JSX.Element;
		}>;
	},
) => JSX.Element;

const appendWorkspaceSelectionToHref = ({
	href,
	liveMode,
	queryKeys,
	selection,
}: {
	href: string;
	liveMode: "preview" | "content" | "builder";
	queryKeys: {
		mode?: string;
		profile: string;
		branch: string;
		revision: string;
	};
	selection: null | PhotonWorkspaceSelection;
}) => {
	const normalizedHref = href.trim();

	if (!normalizedHref.startsWith("/") || normalizedHref.startsWith("//")) {
		return href;
	}

	const url = new URL(normalizedHref, "https://photon.local");

	if (
		liveMode !== "preview" &&
		!url.searchParams.has(queryKeys.mode ?? "mode")
	) {
		url.searchParams.set(queryKeys.mode ?? "mode", liveMode);
	}

	if (selection?.profileId && !url.searchParams.has(queryKeys.profile)) {
		url.searchParams.set(queryKeys.profile, selection.profileId);
	}

	if (selection?.branch && !url.searchParams.has(queryKeys.branch)) {
		url.searchParams.set(queryKeys.branch, selection.branch);
	}

	if (selection?.revisionId && !url.searchParams.has(queryKeys.revision)) {
		url.searchParams.set(queryKeys.revision, selection.revisionId);
	}

	const nextSearch = url.searchParams.toString();

	return `${url.pathname}${nextSearch ? `?${nextSearch}` : ""}${url.hash}`;
};

const normalizeAdminPathPrefix = (prefix?: string) => {
	const normalized = prefix?.trim().replace(/\/+$/u, "");

	return normalized?.startsWith("/") ? normalized : "/photon-admin";
};

const resolvePublicRouteFromHref = (href: string, adminPathPrefix?: string) => {
	const normalizedHref = href.trim();

	if (!normalizedHref.startsWith("/") || normalizedHref.startsWith("//")) {
		return normalizedHref;
	}

	const url = new URL(normalizedHref, "https://photon.local");
	const adminPrefix = normalizeAdminPathPrefix(adminPathPrefix);
	const adminSegments = adminPrefix.split("/").filter(Boolean);
	const pathSegments = url.pathname.split("/").filter(Boolean);

	if (url.pathname === adminPrefix) {
		return "/";
	}

	if (url.pathname.startsWith(`${adminPrefix}/`)) {
		return url.pathname.slice(adminPrefix.length) || "/";
	}

	const nestedAdminPrefixIndex = pathSegments.findIndex((segment, index) =>
		adminSegments.every(
			(adminSegment, offset) => pathSegments[index + offset] === adminSegment,
		),
	);

	if (nestedAdminPrefixIndex >= 0) {
		const publicSegments = pathSegments.slice(
			nestedAdminPrefixIndex + adminSegments.length,
		);

		return publicSegments.length > 0 ? `/${publicSegments.join("/")}` : "/";
	}

	return url.pathname;
};

export const PhotonStudioSurface = ({
	navigationSnapshotKey,
	page,
	canManage,
	isDemoAccess,
	userEmail,
	liveMode,
	currentWorkspace,
	workspaceDashboard,
	draftStorageKey,
	initialSearchSnapshot,
	browserPreferenceScopeKey,
	initialUiState,
	currentPath,
	contentLocale,
	currentSelection,
	currentHeadRevisionId,
	readonlyLabel,
	i18n,
	linkComponent,
	linkFactory,
	prefetch,
	siteFrameExtensions,
	siteFrameContributionRegistry,
	accountTabs,
	interactionSurfaces,
	interactionActions,
	interactionGuards,
	interactionGuardEvaluators,
	interactionSurfaceRenderers,
	versionedState,
	versionedStateTransport,
	queryKeys,
	navigation,
	activeSearchHighlight,
	interfaceLocale,
	interfaceLocaleOptions,
	profileSources,
	onInterfaceLocaleChange,
	workspaceActions,
	workspaceControl,
	onRequestAuth,
	requestAuthAction,
	onLogout,
	onModeChange,
	onContentLocaleChange,
	onOpenPage,
	onNavigateToRoute,
	onRefresh,
	pageService,
	workspaceService,
	registry,
}: PhotonStudioSurfaceProps) => {
	const workspaceDashboardWorkspace = workspaceDashboard?.workspace ?? null;
	const studioWorkspace = toStudioWorkspace(
		currentWorkspace ?? workspaceDashboardWorkspace ?? page.workspace ?? null,
	);
	const studioCapabilities =
		currentWorkspace || workspaceDashboardWorkspace
			? (workspaceDashboard?.capabilities ?? page.capabilities)
			: page.capabilities;
	const documentAggregate = useMemo(() => {
		const baseline = page.metadataBaseline;

		if (!baseline?.documentId) {
			return null;
		}

		return {
			aggregateType: "document",
			aggregateId: baseline.documentId,
			documentKey: baseline.documentId,
			pageKey: page.page.key,
		};
	}, [page.metadataBaseline, page.page.key]);
	const publicSurfaceDocument = useMemo(
		() => composePhotonSurfaceDocument(page.document, page.site),
		[page.document, page.site],
	);
	const collaboration = useMemo(() => {
		const config = page.collaboration ?? undefined;

		if (!config?.presenceEndpoint) {
			return config;
		}

		return {
			...config,
			presenceTransport: async (payload) => {
				const response = await pageService.presence(
					config.presenceEndpoint ?? "",
					payload,
					{
						locale: contentLocale,
						workspace: currentSelection ?? undefined,
					},
				);
				return {
					participants: Array.isArray(response?.participants)
						? (response.participants as PhotonStudioPresenceParticipant[])
						: undefined,
				};
			},
		} satisfies NonNullable<typeof page.collaboration>;
	}, [contentLocale, currentSelection, page.collaboration, pageService]);
	const workspaceAwareLinkComponent = useMemo(() => {
		if (!linkComponent) {
			return undefined;
		}

		const LinkComponent = linkComponent;

		return function PhotonWorkspaceAwareLink(props: PhotonLinkComponentProps) {
			return (
				<LinkComponent
					{...props}
					href={appendWorkspaceSelectionToHref({
						href: props.href,
						liveMode,
						queryKeys,
						selection: currentSelection,
					})}
				/>
			);
		};
	}, [currentSelection, linkComponent, liveMode, queryKeys]);
	const workspaceAwareLinkFactory = useCallback<PhotonLinkFactory>(
		(href, options) =>
			appendWorkspaceSelectionToHref({
				href: linkFactory ? linkFactory(href, options) : href,
				liveMode,
				queryKeys,
				selection: currentSelection,
			}),
		[currentSelection, linkFactory, liveMode, queryKeys],
	);
	const workspaceAwarePrefetch = useCallback<PhotonPrefetchHandler>(
		(href) => {
			if (!prefetch) {
				return;
			}

			void prefetch(workspaceAwareLinkFactory(href));
		},
		[prefetch, workspaceAwareLinkFactory],
	);
	const navigateSurfaceHref = useCallback(
		(href: string) => {
			const targetHref = workspaceAwareLinkFactory(href);

			onNavigateToRoute(
				resolvePublicRouteFromHref(targetHref, navigation?.adminPathPrefix),
			);
		},
		[navigation?.adminPathPrefix, onNavigateToRoute, workspaceAwareLinkFactory],
	);
	const resolvedInteractionSurfaceRenderers = useMemo(
		() => ({
			"photon.site-search": PhotonSiteSearchSurfaceRenderer,
			...(interactionSurfaceRenderers ?? {}),
		}),
		[interactionSurfaceRenderers],
	);
	const latestHeadRevisionIdRef = useRef(currentHeadRevisionId);
	useEffect(() => {
		latestHeadRevisionIdRef.current = currentHeadRevisionId;
	}, [currentHeadRevisionId]);
	const resolveExpectedHeadRevisionId = useCallback(
		(candidate?: null | string) =>
			candidate ?? latestHeadRevisionIdRef.current ?? currentHeadRevisionId,
		[currentHeadRevisionId],
	);
	const resolveSavedHeadRevisionId = useCallback(
		(saved: { revision?: unknown; workspace?: unknown }) => {
			const nextHeadRevisionId =
				(saved.revision as { id?: null | string } | null)?.id ??
				(saved.workspace as { headRevisionId?: null | string } | null)
					?.headRevisionId ??
				latestHeadRevisionIdRef.current ??
				currentHeadRevisionId;

			latestHeadRevisionIdRef.current = nextHeadRevisionId;

			return nextHeadRevisionId;
		},
		[currentHeadRevisionId],
	);
	// Stable selection key — used as the cache invalidation trigger below.
	const selectionKey = useMemo(
		() =>
			currentSelection
				? `${currentSelection.profileId}:${currentSelection.branch}:${currentSelection.revisionId ?? ""}`
				: "",
		[currentSelection],
	);
	// Per-route cache of resolved usages, keyed by route. The cache is wiped
	// when any global parameter (locale / selection / head revision) changes;
	// otherwise it survives re-renders so the palette library tab does not
	// re-fan-out to every catalog page on every blur or save.
	type LibraryUsageEntry = Awaited<
		ReturnType<PhotonComponentLibraryUsageProvider>
	>[number];
	const usageRouteCacheRef = useRef<Map<string, Promise<LibraryUsageEntry[]>>>(
		new Map(),
	);
	useEffect(() => {
		usageRouteCacheRef.current = new Map();
	}, [contentLocale, selectionKey, currentHeadRevisionId]);
	// Stable refs let the provider's identity stay constant across renders
	// while still observing the latest catalog and selection values.
	const usageProviderInputsRef = useRef({
		pages: page.pages,
		currentPageKey: page.page.key,
		currentSelection,
		contentLocale,
	});
	useEffect(() => {
		usageProviderInputsRef.current = {
			pages: page.pages,
			currentPageKey: page.page.key,
			currentSelection,
			contentLocale,
		};
	}, [contentLocale, currentSelection, page.pages, page.page.key]);
	const componentLibraryUsageProvider =
		useCallback<PhotonComponentLibraryUsageProvider>(
			async ({ itemIds }) => {
				const inputs = usageProviderInputsRef.current;
				const itemIdSet = new Set(itemIds ?? []);
				const candidatePages = inputs.pages.filter(
					(catalogPage) =>
						catalogPage.kind === "page" &&
						catalogPage.canOpen &&
						catalogPage.key !== inputs.currentPageKey,
				);
				const cache = usageRouteCacheRef.current;
				const usageGroups = await Promise.all(
					candidatePages.map(async (catalogPage) => {
						const cacheKey = `${catalogPage.route}::${catalogPage.key}`;
						let pendingUsages = cache.get(cacheKey);

						if (!pendingUsages) {
							pendingUsages = (async () => {
								const resolvedPage = await pageService.resolvePage(
									catalogPage.route,
									{
										locale: inputs.contentLocale,
										workspace: inputs.currentSelection ?? undefined,
									},
								);

								return collectPhotonComponentLibraryUsages(
									resolvedPage.document,
									"workspacePage",
								).map((usage) => ({
									...usage,
									source: "workspacePage" as const,
									documentId: catalogPage.key,
									documentLabel: catalogPage.name,
									route: catalogPage.route,
								}));
							})();
							cache.set(cacheKey, pendingUsages);
						}

						try {
							const cachedUsages = await pendingUsages;

							return cachedUsages.filter(
								(usage) => itemIdSet.size === 0 || itemIdSet.has(usage.itemId),
							);
						} catch {
							cache.delete(cacheKey);
							return [];
						}
					}),
				);

				return usageGroups.flat();
			},
			[pageService],
		);
	const siteSettingsSubtabs = useMemo(() => {
		const subtabs: Array<{
			key: string;
			label: string;
			description?: string;
			component: () => JSX.Element;
		}> = [];

		if (workspaceDashboard) {
			subtabs.push({
				key: "workspace",
				label: "Workspace",
				description:
					"Manage profiles, branches, revisions and merge flows without leaving builder settings.",
				component: () => (
					<PhotonWorkspaceContent
						dashboard={workspaceDashboard}
						selection={currentSelection}
						readonlyLabel={readonlyLabel}
						workspaceService={workspaceService}
						interfaceLocale={interfaceLocale}
						interfaceLocaleOptions={interfaceLocaleOptions}
						profileSources={profileSources}
						onInterfaceLocaleChange={(locale) =>
							onInterfaceLocaleChange(
								coerceInterfaceLocale(locale, {
									supported: interfaceLocaleOptions.map(
										(option) => option.code,
									),
									fallback: interfaceLocale,
								}),
							)
						}
						onSelectionChange={workspaceActions.onSelectionChange}
						onActivateProfile={workspaceActions.onActivateProfile}
						onToggleMainBranchLock={workspaceActions.onToggleMainBranchLock}
						onCreateBranch={workspaceActions.onCreateBranch}
						onCreateProfile={workspaceActions.onCreateProfile}
						onPreviewMerge={workspaceActions.onPreviewMerge}
						onApplyMerge={workspaceActions.onApplyMerge}
						variant="settings"
					/>
				),
			});
		}

		if (documentAggregate && versionedStateTransport) {
			subtabs.push({
				key: "versioned-state",
				label: "History",
				description:
					"Inspect document revisions, read-only lenses, restores, releases and editor-visible operations.",
				component: () => (
					<PhotonVersionedStateStudioPanel
						title={page.page.name}
						aggregate={documentAggregate}
						transport={versionedStateTransport}
						modules={versionedState ?? []}
						readonly={
							Boolean(readonlyLabel) ||
							page.metadataBaseline?.writable === false
						}
						expectedAggregateVersion={
							page.metadataBaseline?.expectedAggregateVersion ?? null
						}
						serverDraftPresent={page.metadataBaseline?.hasServerDraft ?? null}
						scopeId={page.metadataBaseline?.scopeId ?? null}
						draftBodyEnabled={page.metadataBaseline?.draftBody ?? false}
						onRefresh={onRefresh}
					/>
				),
			});
		}

		return subtabs;
	}, [
		currentSelection,
		documentAggregate,
		interfaceLocale,
		interfaceLocaleOptions,
		onInterfaceLocaleChange,
		onRefresh,
		page.metadataBaseline?.expectedAggregateVersion,
		page.page.name,
		profileSources,
		readonlyLabel,
		versionedState,
		versionedStateTransport,
		workspaceActions,
		workspaceDashboard,
		workspaceService,
	]);

	return (
		<div className="relative">
			<PhotonPublicProvider
				initialDocument={publicSurfaceDocument}
				initialResources={page.resources}
				initialPageSettings={page.pageSettings}
				initialSite={page.site}
				registry={registry as Parameters<typeof PhotonStudio>[0]["registry"]}
				workspace={studioWorkspace}
				capabilities={studioCapabilities}
				initialMode={liveMode}
				isAdmin={canManage}
				i18n={i18n}
				searchSite={async ({ query, limit }) =>
					(
						await pageService.search(query, limit, {
							locale: contentLocale,
							workspace: currentSelection ?? undefined,
						})
					).results
				}
				requestAuth={onRequestAuth}
				requestAuthAction={requestAuthAction}
				navigate={navigateSurfaceHref}
				prefetch={workspaceAwarePrefetch}
				linkComponent={workspaceAwareLinkComponent}
				linkFactory={workspaceAwareLinkFactory}
				navigation={navigation}
				siteFrameExtensions={siteFrameExtensions}
				siteFrameContributionRegistry={siteFrameContributionRegistry}
				accountTabs={accountTabs}
				interactionSurfaces={interactionSurfaces}
				interactionActions={interactionActions}
				interactionGuards={interactionGuards}
				interactionGuardEvaluators={interactionGuardEvaluators}
				interactionSurfaceRenderers={resolvedInteractionSurfaceRenderers}
			>
				<PhotonStudioWithSiteSubtabs
					key={navigationSnapshotKey}
					initialDocument={page.document}
					initialResources={page.resources}
					initialPageSettings={page.pageSettings}
					initialSite={page.site}
					registry={registry as Parameters<typeof PhotonStudio>[0]["registry"]}
					canManage={canManage}
					isDemoAccess={isDemoAccess}
					userEmail={userEmail}
					initialMode={liveMode}
					workspace={studioWorkspace}
					capabilities={studioCapabilities}
					metadataBaseline={page.metadataBaseline ?? undefined}
					collaboration={collaboration}
					draftStorageKey={draftStorageKey}
					autosaveStorageKey={PHOTON_AUTOSAVE_STORAGE_KEY}
					currentPage={page.page}
					pages={page.pages}
					componentLibraryUsageProvider={componentLibraryUsageProvider}
					onRequestAuth={onRequestAuth}
					requestAuthAction={requestAuthAction}
					onLogout={onLogout}
					onModeChange={onModeChange}
					onContentLocaleChange={onContentLocaleChange}
					onOpenPage={onOpenPage}
					onCreatePage={async (input, context) => {
						const expectedHeadRevisionId = resolveExpectedHeadRevisionId();

						if (
							!currentSelection ||
							!expectedHeadRevisionId ||
							workspaceDashboard?.capabilities?.canCommit !== true
						) {
							toast.error("This workspace is read-only");
							return;
						}

						const created = await pageService.createPage(
							{
								name: input.name,
								route: input.route,
								document: resolvePhotonSdkShellSafeDocument(
									clonePhotonSdkValue(
										input.duplicateCurrent ? context.document : page.document,
									),
									context.site,
								),
								pageSettings: clonePhotonSdkValue(
									input.duplicateCurrent
										? context.pageSettings
										: page.pageSettings,
								),
								site: clonePhotonSdkValue(context.site),
								workspace: currentSelection,
								expectedHeadRevisionId,
								bodySnapshot: input.bodySnapshot,
								commitMessage: `Create page ${input.name}`,
								saveMode: "manual",
							},
							{
								locale: contentLocale,
							},
						);
						resolveSavedHeadRevisionId(created);
						toast.success(`Page ${input.name} added to this profile`);
						onRefresh();
					}}
					onSaveDocument={async (payload, context) => {
						const expectedHeadRevisionId = resolveExpectedHeadRevisionId(
							payload.expectedHeadRevisionId,
						);

						if (
							!currentSelection ||
							!expectedHeadRevisionId ||
							workspaceDashboard?.capabilities?.canCommit !== true
						) {
							toast.error("This workspace is read-only");
							return {
								...payload,
								workspace: workspaceDashboard?.workspace ?? payload.workspace,
								metadataBaseline: page.metadataBaseline ?? null,
								collaboration: page.collaboration ?? null,
								expectedHeadRevisionId:
									expectedHeadRevisionId ?? payload.expectedHeadRevisionId,
								document: page.document,
								resources: page.resources,
								pageSettings: page.pageSettings,
								site: page.site,
							};
						}

						const nextPageSettings = clonePhotonSdkValue(payload.pageSettings);
						const pageSettingsPage =
							(nextPageSettings.page as Record<string, unknown> | undefined) ??
							{};
						const nextPageName =
							typeof pageSettingsPage.name === "string" &&
							pageSettingsPage.name.trim()
								? pageSettingsPage.name.trim()
								: page.page.name;
						const nextPageRoute =
							typeof pageSettingsPage.path === "string" &&
							pageSettingsPage.path.trim()
								? pageSettingsPage.path.trim()
								: page.page.route;
						const nextPage: PhotonPageCatalogItem = {
							...page.page,
							name: nextPageName,
							route: nextPageRoute,
							routePattern: nextPageRoute,
							navigationRoute: nextPageRoute,
						};
						const saved = await pageService.savePage(
							{
								pageKey: page.page.key,
								path: nextPage.route,
								document: resolvePhotonSdkShellSafeDocument(
									payload.document,
									payload.site,
								),
								resources: clonePhotonSdkValue(payload.resources),
								pageSettings: nextPageSettings,
								site: clonePhotonSdkValue(payload.site),
								workspace: currentSelection,
								expectedHeadRevisionId,
								expectedAggregateVersion: payload.expectedAggregateVersion,
								bodySnapshot: payload.bodySnapshot,
								commitMessage:
									context.reason === "autosave"
										? `Autosave ${nextPage.name}`
										: `Save ${nextPage.name}`,
								saveMode: context.reason === "autosave" ? "autosave" : "manual",
							},
							{
								locale: contentLocale,
							},
						);
						const nextHeadRevisionId = resolveSavedHeadRevisionId(saved);
						const nextWorkspace = saved.workspace
							? {
									...saved.workspace,
									headRevisionId: nextHeadRevisionId,
								}
							: null;

						if (
							nextPage.route !== currentPath &&
							nextPage.route.trim() !== ""
						) {
							onNavigateToRoute(nextPage.route);
						}

						return {
							...payload,
							workspace:
								nextWorkspace ??
								workspaceDashboard?.workspace ??
								payload.workspace,
							metadataBaseline: saved.metadataBaseline ?? null,
							collaboration: saved.collaboration ?? null,
							expectedHeadRevisionId: nextHeadRevisionId,
							saveMode: context.reason === "autosave" ? "autosave" : "manual",
							document: saved.document,
							resources: saved.resources,
							pageSettings: saved.pageSettings,
							site: saved.site,
						};
					}}
					onUploadMedia={(input) =>
						pageService.uploadTemporaryMedia(input, {
							locale: contentLocale,
						})
					}
					onSearch={async ({ query, limit }) =>
						(
							await pageService.search(query, limit, {
								locale: contentLocale,
								workspace: currentSelection ?? undefined,
							})
						).results
					}
					navigate={navigateSurfaceHref}
					prefetch={workspaceAwarePrefetch}
					activeSearchHighlight={activeSearchHighlight}
					linkComponent={workspaceAwareLinkComponent}
					linkFactory={workspaceAwareLinkFactory}
					siteFrameExtensions={siteFrameExtensions}
					siteFrameContributionRegistry={siteFrameContributionRegistry}
					accountTabs={accountTabs}
					interactionSurfaces={interactionSurfaces}
					interactionActions={interactionActions}
					interactionGuards={interactionGuards}
					interactionGuardEvaluators={interactionGuardEvaluators}
					interactionSurfaceRenderers={resolvedInteractionSurfaceRenderers}
					i18n={i18n}
					siteSettingsSubtabs={siteSettingsSubtabs}
					hydrateModePreference={false}
					initialSearchSnapshot={initialSearchSnapshot}
					initialUiState={initialUiState}
					browserPreferenceScopeKey={browserPreferenceScopeKey}
					showInterfaceLocaleControl={false}
					workspaceControl={workspaceControl}
					title="Profile-based photon workspace"
					description="Open any profile, branch or historical revision. The builder surface stays the same while saves, locks and merge history follow the selected workspace."
					renderContentNotice={
						readonlyLabel ? (
							<div
								className="rounded-[26px] border border-amber-300/40 bg-amber-100/80 px-5 py-4 text-sm text-amber-950"
								data-testid="photon-workspace-readonly-notice"
							>
								{readonlyLabel}. This view stays detached from writable branch
								heads until you switch back to a writable workspace.
							</div>
						) : undefined
					}
				/>
			</PhotonPublicProvider>

			{readonlyLabel && workspaceDashboard?.workspace ? (
				<div
					className="absolute inset-0 z-[70] bg-white/10 backdrop-blur-[1px]"
					data-testid="photon-workspace-readonly-overlay"
				/>
			) : null}
		</div>
	);
};
