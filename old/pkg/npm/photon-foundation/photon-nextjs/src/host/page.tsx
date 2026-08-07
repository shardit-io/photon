"use client";

import type { PhotonMode } from "@init/photon";
import { emitPhotonLocaleAnalyticsEvent } from "@init/photon";
import {
	normalizePhotonSelectionForMode,
	resolvePhotonMode,
} from "@init/photon/sdk";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { getPhotonStudioPreferenceScopeKey } from "../constants";
import {
	applyPhotonHostWorkspaceSelectionToSearchParams,
	buildPhotonHostWorkspaceSelection,
	getPhotonHostWorkspaceSelectionFromSearchParams,
	normalizePhotonHostResolvedPage,
	preservePhotonHostSearchParams,
	resolvePhotonHostCurrentWorkspace,
	resolvePhotonHostInterfaceLocale,
	resolvePhotonHostRouteLocale,
	resolvePhotonHostSearchHighlight,
	shouldHydratePhotonHostResolvedPage,
	photonHostInterfaceLocales,
} from "./helpers";
import type {
	PhotonHostPageProps,
	PhotonHostWorkspaceDashboard,
	PhotonHostWorkspaceSelection,
} from "./types";
import {
	usePhotonHostSearchParamsSnapshot,
	PhotonHostSearchParamsProvider,
} from "./use-search-params-snapshot";

const defaultQueryKeys = {
	contentLocale: "contentLocale",
	profile: "photonProfile",
	branch: "photonBranch",
	revision: "photonRevision",
} as const;

const toNavigationSelection = (
	selection: undefined | null | Partial<PhotonHostWorkspaceSelection>,
) =>
	selection?.profileId && selection.branch
		? {
				profileId: selection.profileId,
				branch: selection.branch,
				revisionId: selection.revisionId ?? null,
			}
		: undefined;

const serializeNavigationHref = (
	href: string | { pathname: string; query: Record<string, string> },
) => {
	if (typeof href === "string") {
		return href;
	}

	const params = new URLSearchParams(href.query);
	const query = params.toString();

	return query ? `${href.pathname}?${query}` : href.pathname;
};

const normalizePhotonHostAdminPathPrefix = (prefix?: string) => {
	const normalized = prefix?.trim().replace(/\/+$/u, "");

	return normalized?.startsWith("/") ? normalized : "/photon-admin";
};

const applyPhotonHostAdminPathPrefix = (pathname: string, prefix?: string) => {
	const normalizedPrefix = normalizePhotonHostAdminPathPrefix(prefix);

	if (
		pathname === normalizedPrefix ||
		pathname.startsWith(`${normalizedPrefix}/`)
	) {
		return pathname;
	}

	return pathname === "/"
		? normalizedPrefix
		: `${normalizedPrefix}${pathname}`;
};

const matchesWorkspaceSelection = (
	selection: null | undefined | Partial<PhotonHostWorkspaceSelection>,
	workspace:
		| null
		| undefined
		| {
				ref?: Partial<PhotonHostWorkspaceSelection> | null;
		  },
) => {
	if (!selection?.profileId) {
		return true;
	}

	const workspaceRef = workspace?.ref;

	if (!workspaceRef?.profileId) {
		return false;
	}

	return (
		workspaceRef.profileId === selection.profileId &&
		(workspaceRef.branch ?? "main") === (selection.branch ?? "main") &&
		(workspaceRef.revisionId ?? null) === (selection.revisionId ?? null)
	);
};

const matchesNavigationSelection = (
	current: null | undefined | Partial<PhotonHostWorkspaceSelection>,
	next: null | undefined | Partial<PhotonHostWorkspaceSelection>,
) => {
	const currentProfileId = current?.profileId ?? null;
	const nextProfileId = next?.profileId ?? null;

	if (currentProfileId !== nextProfileId) {
		return false;
	}

	return (
		(current?.branch ?? "main") === (next?.branch ?? "main") &&
		(current?.revisionId ?? null) === (next?.revisionId ?? null)
	);
};

export const PhotonHostPage = <
	I18nValue,
	WorkspaceDashboard extends
		PhotonHostWorkspaceDashboard = PhotonHostWorkspaceDashboard,
	WorkspacePanel = unknown,
	WorkspaceActions = unknown,
>({
	initialPage,
	initialWorkspaceDashboard,
	initialRequestedSelection,
	initialSearchSnapshot,
	initialStudioUiState,
	initialMode,
	currentPath,
	routeLocale,
	contentLocale,
	adminPathPrefix,
	access,
	auth,
	services,
	router,
	interfaceLocaleOptions,
	renderChrome,
	renderStudio,
	createI18n,
	storage,
	queryKeys = defaultQueryKeys,
	supportedRouteLocales,
	useWorkspacePanel,
	useWorkspaceActions,
	useShortcuts,
}: PhotonHostPageProps<
	I18nValue,
	WorkspaceDashboard,
	WorkspacePanel,
	WorkspaceActions
>) => {
	const { searchParams: currentSearchParams, setSearchParamsSnapshot } =
		usePhotonHostSearchParamsSnapshot(initialSearchSnapshot ?? "");
	const resolvedInterfaceLocaleOptions =
		interfaceLocaleOptions ?? photonHostInterfaceLocales;
	const [authDialogOpen, setAuthDialogOpen] = useState(false);
	const [workspaceDashboard, setWorkspaceDashboard] = useState(
		initialWorkspaceDashboard,
	);
	const [resolvedPage, setResolvedPage] = useState(() =>
		normalizePhotonHostResolvedPage(initialPage),
	);
	const [interfaceLocale, setInterfaceLocaleState] = useState(() =>
		resolvePhotonHostInterfaceLocale(
			null,
			routeLocale,
			resolvedInterfaceLocaleOptions.map((l) => l.code),
		),
	);
	const setInterfaceLocale = useCallback(
		(nextLocale: string) => {
			setInterfaceLocaleState((previous) => {
				if (previous !== nextLocale) {
					emitPhotonLocaleAnalyticsEvent({
						name: "interface_locale_switch",
						locale: nextLocale,
						previousLocale: previous,
						context: { currentPath },
					});
				}
				return nextLocale;
			});
		},
		[currentPath],
	);

	const requestedSelection = useMemo(
		() =>
			getPhotonHostWorkspaceSelectionFromSearchParams(
				currentSearchParams,
				queryKeys,
			),
		[currentSearchParams, queryKeys],
	);
	const normalizedInitialPage = useMemo(
		() => normalizePhotonHostResolvedPage(initialPage),
		[initialPage],
	);
	const currentWorkspace = useMemo(
		() => resolvePhotonHostCurrentWorkspace(workspaceDashboard),
		[workspaceDashboard],
	);
	const currentSelection = useMemo(
		() =>
			requestedSelection ??
			buildPhotonHostWorkspaceSelection(currentWorkspace),
		[currentWorkspace, requestedSelection],
	);
	const canApplyInitialWorkspaceDashboard = useMemo(
		() =>
			matchesWorkspaceSelection(
				requestedSelection,
				resolvePhotonHostCurrentWorkspace(initialWorkspaceDashboard),
			),
		[initialWorkspaceDashboard, requestedSelection],
	);
	const canApplyInitialResolvedPage = useMemo(
		() =>
			matchesWorkspaceSelection(
				requestedSelection,
				resolvePhotonHostCurrentWorkspace(normalizedInitialPage),
			),
		[normalizedInitialPage, requestedSelection],
	);
	const activeSearchHighlight = useMemo(
		() => resolvePhotonHostSearchHighlight(currentSearchParams),
		[currentSearchParams],
	);
	const liveMode = useMemo(
		() =>
			access.canManage
				? resolvePhotonMode(
						currentSearchParams.get("mode"),
						true,
						initialMode,
					)
				: "preview",
		[access.canManage, currentSearchParams, initialMode],
	);
	const resolveNavigationMode = useCallback(
		(fallback: PhotonMode = liveMode) => {
			if (!access.canManage) {
				return "preview" as const;
			}

			if (typeof window === "undefined") {
				return fallback;
			}

			const browserSearchParams = new URLSearchParams(window.location.search);
			return resolvePhotonMode(
				browserSearchParams.get("mode"),
				true,
				fallback,
			);
		},
		[access.canManage, liveMode],
	);
	const resolveSelectionForMode = useCallback(
		(
			mode: PhotonMode,
			selection = currentSelection ?? undefined,
		): PhotonHostWorkspaceSelection | undefined =>
			toNavigationSelection(
				normalizePhotonSelectionForMode(selection, mode),
			),
		[currentSelection],
	);
	const currentHeadRevisionId =
		currentWorkspace?.headRevisionId ??
		workspaceDashboard?.workspace?.headRevisionId ??
		workspaceDashboard?.revision?.id ??
		null;
	const hasEventSourcedDocumentWorkspace = Boolean(
		resolvedPage.metadataBaseline?.documentId,
	);
	const readonlyLabel = !workspaceDashboard?.workspace
		? access.canManage && !hasEventSourcedDocumentWorkspace
			? "Create a profile to unlock editing"
			: null
		: workspaceDashboard.capabilities?.isReadonlyRevision
			? `Revision ${workspaceDashboard.workspace.ref.revisionId ?? "detached"}`
			: workspaceDashboard.branchPolicy?.isLocked &&
					workspaceDashboard.branchPolicy.isMainBranch
				? "Main branch locked"
				: workspaceDashboard.branchPolicy?.directWritePolicy === "forbidden"
					? "Main branch is protected"
					: null;
	const draftStorageKey = storage.createDraftStorageKey({
		currentPath,
		contentLocale,
		selection: currentSelection,
		currentHeadRevisionId,
	});
	const browserPreferenceScopeKey = getPhotonStudioPreferenceScopeKey(
		currentPath,
		contentLocale,
		currentSelection,
	);
	const i18n = useMemo(
		() =>
			createI18n({
				routeLocale,
				contentLocale,
				interfaceLocale,
				site: resolvedPage.site,
				interfaceLocales: [...resolvedInterfaceLocaleOptions],
			}),
		[
			contentLocale,
			createI18n,
			interfaceLocale,
			resolvedPage.site,
			routeLocale,
		],
	);
	// `navigationSnapshotKey` is used as a React `key` on the Studio root.
	// It must change only when we genuinely want the Studio to remount —
	// path / locale / workspace selection. It must NOT include the resolved
	// page content: every fresh resolve produces a slightly different
	// payload, which used to remount the entire Studio (cancelling all
	// in-flight network requests and re-firing every effect from scratch),
	// producing the post-load `pages/resolve` flood the user reported.
	// Content updates flow through React reconciliation via the `page`
	// prop and through the Studio's own `syncExternalState` effect.
	const navigationSnapshotKey = `${currentPath}:${routeLocale}:${contentLocale}:${currentSelection?.profileId ?? "default"}:${currentSelection?.branch ?? "main"}:${currentSelection?.revisionId ?? "head"}`;
	const workspacePanel = useWorkspacePanel({
		canManage: access.canManage,
		hasDashboard: workspaceDashboard !== null,
	});

	const buildPageTarget = useCallback(
		(
			route: string,
			mode: PhotonMode,
			options?: {
				baseSearchParams?: URLSearchParams;
				locale?: string;
				selection?: PhotonHostWorkspaceSelection;
			},
		) => {
			const normalizedRoute = route.trim() || "/";
			const url = new URL(normalizedRoute, "https://photon.local");
			const params = preservePhotonHostSearchParams(
				new URLSearchParams(
					options?.baseSearchParams?.toString() ??
						currentSearchParams.toString(),
				),
				url.pathname,
			);

			for (const [key, value] of url.searchParams.entries()) {
				params.set(key, value);
			}
			const effectiveMode = access.canManage ? mode : "preview";
			const effectiveRouteLocale = access.canManage
				? resolvePhotonHostRouteLocale(
						options?.locale,
						routeLocale,
						supportedRouteLocales,
					)
				: routeLocale;

			if (effectiveMode === "preview" && !access.canManage) {
				params.delete("mode");
			} else {
				params.set("mode", effectiveMode);
			}

			params.delete(queryKeys.contentLocale);

			if (options?.selection) {
				applyPhotonHostWorkspaceSelectionToSearchParams(
					params,
					options.selection,
					queryKeys,
				);
			} else {
				params.delete(queryKeys.profile);
				params.delete(queryKeys.branch);
				params.delete(queryKeys.revision);
			}

			const navigationPathname = access.canManage
				? applyPhotonHostAdminPathPrefix(url.pathname, adminPathPrefix)
				: url.pathname;
			const nextQuery = Object.fromEntries(params.entries());

			return {
				href:
					Object.keys(nextQuery).length > 0
						? {
								pathname: navigationPathname,
								query: nextQuery,
							}
						: navigationPathname,
				locale: effectiveRouteLocale,
				pathname: url.pathname,
			};
		},
		[
			access.canManage,
			adminPathPrefix,
			currentSearchParams,
			queryKeys,
			routeLocale,
			supportedRouteLocales,
		],
	);

	const navigateToPage = useCallback(
		(
			method: "push" | "replace",
			route: string,
			mode: PhotonMode,
			options?: {
				baseSearchParams?: URLSearchParams;
				locale?: string;
				selection?: PhotonHostWorkspaceSelection;
			},
		) => {
			const target = buildPageTarget(route, mode, options);
			const serializedTargetHref = serializeNavigationHref(target.href);
			const nextTarget = new URL(
				serializedTargetHref,
				"https://photon.local",
			);
			const nextSearch = nextTarget.search.startsWith("?")
				? nextTarget.search.slice(1)
				: nextTarget.search;
			const shouldUseHistoryNavigation =
				typeof window !== "undefined" &&
				target.locale === routeLocale &&
				target.pathname === currentPath &&
				matchesNavigationSelection(
					currentSelection,
					options?.selection ?? null,
			);

			if (shouldUseHistoryNavigation && typeof window !== "undefined") {
				const nextRelativeUrl = `${window.location.pathname}${nextTarget.search}${nextTarget.hash}`;

				if (method === "replace") {
					window.history.replaceState(null, "", nextRelativeUrl);
					setSearchParamsSnapshot(nextSearch);
					return;
				}

				window.history.pushState(null, "", nextRelativeUrl);
				setSearchParamsSnapshot(nextSearch);
				return;
			}

			setSearchParamsSnapshot(nextSearch);

			if (method === "replace") {
				router.replace(serializedTargetHref, { locale: target.locale });
				return;
			}

			router.push(serializedTargetHref, { locale: target.locale });
		},
		[
			buildPageTarget,
			currentPath,
			currentSelection,
			routeLocale,
			router,
			setSearchParamsSnapshot,
		],
	);

	const refreshWorkspaceDashboard = useCallback(
		async (
			selection?: null | Partial<PhotonHostWorkspaceSelection>,
		) => {
			try {
				const nextDashboard = await services.resolveDashboard(
					selection ??
						currentSelection ??
						initialRequestedSelection ??
						undefined,
				);
				setWorkspaceDashboard(nextDashboard);
				return nextDashboard;
			} catch {
				return workspaceDashboard;
			}
		},
		[currentSelection, initialRequestedSelection, services, workspaceDashboard],
	);
	const updateWorkspaceSelection = useCallback(
		(selection: PhotonHostWorkspaceSelection) =>
			(async () => {
				const resolveNextRoute = async () => {
					try {
						const resolved = await services.resolvePage(currentPath, {
							locale: contentLocale,
							workspace: selection,
						});

						return (
							resolved.page.navigationRoute ??
							resolved.page.route ??
							currentPath
						);
					} catch {
						try {
							const resolved = await services.resolvePage("/", {
								locale: contentLocale,
								workspace: selection,
							});

							return (
								resolved.page.navigationRoute ?? resolved.page.route ?? "/"
							);
						} catch {
							return "/";
						}
					}
				};

				const nextRoute = await resolveNextRoute();
				navigateToPage("replace", nextRoute, resolveNavigationMode(liveMode), {
					selection,
				});
			})(),
		[
			contentLocale,
			currentPath,
			liveMode,
			navigateToPage,
			resolveNavigationMode,
			services,
		],
	);
	const workspaceActions = useWorkspaceActions({
		contentLocale,
		currentSelection,
		workspaceDashboard,
		setWorkspaceDashboard,
		updateWorkspaceSelection,
		refreshWorkspaceDashboard,
	});

	useShortcuts?.({
		enabled: access.canManage && workspaceDashboard !== null,
		onToggleWorkspace:
			typeof workspacePanel === "object" &&
			workspacePanel !== null &&
			"toggle" in workspacePanel &&
			typeof workspacePanel.toggle === "function"
				? workspacePanel.toggle.bind(workspacePanel)
				: () => {},
		onModeChange: (mode) =>
			navigateToPage("replace", currentPath, mode, {
				selection: resolveSelectionForMode(mode),
			}),
	});

	useEffect(() => {
		if (!access.isDemoAccess && canApplyInitialWorkspaceDashboard) {
			setWorkspaceDashboard(initialWorkspaceDashboard);
		}
	}, [
		access.isDemoAccess,
		canApplyInitialWorkspaceDashboard,
		initialWorkspaceDashboard,
	]);

	useEffect(() => {
		if (
			!access.canManage ||
			access.isDemoAccess ||
			workspaceDashboard !== null
		) {
			return;
		}

		let cancelled = false;

		const hydrateWorkspaceDashboard = async () => {
			try {
				const nextDashboard = await services.resolveDashboard(
					requestedSelection ?? initialRequestedSelection ?? undefined,
				);

				if (!cancelled) {
					setWorkspaceDashboard(nextDashboard);
				}
			} catch {
				// Keep the editor usable without workspace controls if the profile
				// backend is unavailable.
			}
		};

		void hydrateWorkspaceDashboard();

		return () => {
			cancelled = true;
		};
	}, [
		access.canManage,
		access.isDemoAccess,
		initialRequestedSelection,
		requestedSelection,
		services,
		workspaceDashboard,
	]);

	useEffect(() => {
		if (
			!access.canManage ||
			access.isDemoAccess ||
			!requestedSelection?.profileId ||
			matchesWorkspaceSelection(requestedSelection, currentWorkspace)
		) {
			return;
		}

		let cancelled = false;

		const reconcileRequestedWorkspaceSelection = async () => {
			try {
				const nextDashboard =
					await services.resolveDashboard(requestedSelection);

				if (
					!cancelled &&
					matchesWorkspaceSelection(
						requestedSelection,
						resolvePhotonHostCurrentWorkspace(nextDashboard),
					)
				) {
					setWorkspaceDashboard(nextDashboard);
					return;
				}

				if (!cancelled) {
					navigateToPage(
						"replace",
						currentPath,
						resolveNavigationMode(liveMode),
						{
							baseSearchParams: new URLSearchParams(
								currentSearchParams.toString(),
							),
							selection: undefined,
						},
					);
				}
			} catch {
				if (!cancelled) {
					navigateToPage(
						"replace",
						currentPath,
						resolveNavigationMode(liveMode),
						{
							baseSearchParams: new URLSearchParams(
								currentSearchParams.toString(),
							),
							selection: undefined,
						},
					);
				}
			}
		};

		void reconcileRequestedWorkspaceSelection();

		return () => {
			cancelled = true;
		};
	}, [
		access.canManage,
		access.isDemoAccess,
		currentPath,
		currentSearchParams,
		liveMode,
		navigateToPage,
		requestedSelection,
		resolveNavigationMode,
		services,
		currentWorkspace,
	]);

	useEffect(() => {
		if (canApplyInitialResolvedPage) {
			setResolvedPage(normalizedInitialPage);
		}
	}, [canApplyInitialResolvedPage, normalizedInitialPage]);

	// Tracks the (path, revision, selection, locale) tuple we've already
	// hydrated so we never re-fire `pages/resolve` for an identical key.
	// Without this, every render where any dep object identity changes (the
	// post-save revision bump in particular) used to fire a fresh resolve.
	const lastHydratedKeyRef = useRef<string | null>(null);

	useEffect(() => {
		const hydrationKey = [
			currentPath,
			currentHeadRevisionId ?? "",
			currentSelection
				? `${currentSelection.profileId}:${currentSelection.branch}:${currentSelection.revisionId ?? ""}`
				: "",
			contentLocale,
		].join("|");

		let cancelled = false;

		const hydrateResolvedPage = async () => {
			try {
				const nextPage = await services.resolvePage(currentPath, {
					locale: contentLocale,
					workspace: currentSelection ?? undefined,
				});

				if (!cancelled) {
					const { workspace, capabilities, ...resolvedPageView } = nextPage;
					setResolvedPage(
						normalizePhotonHostResolvedPage({
							...resolvedPageView,
							...(workspace ? { workspace } : {}),
							...(capabilities ? { capabilities } : {}),
						}),
					);
					lastHydratedKeyRef.current = hydrationKey;
				}
			} catch {
				if (!cancelled) {
					setResolvedPage(normalizedInitialPage);
				}
			}
		};

		const shouldHydrateResolvedPage =
			shouldHydratePhotonHostResolvedPage({
				isDemoAccess: access.isDemoAccess,
				currentSelection,
				canApplyInitialResolvedPage,
				currentHeadRevisionId,
				initialWorkspace: normalizedInitialPage.workspace,
			});

		if (shouldHydrateResolvedPage) {
			if (lastHydratedKeyRef.current === hydrationKey) {
				return () => {
					cancelled = true;
				};
			}

			void hydrateResolvedPage();
			return () => {
				cancelled = true;
			};
		}

		setResolvedPage(normalizedInitialPage);
		lastHydratedKeyRef.current = hydrationKey;
		return () => {
			cancelled = true;
		};
	}, [
		access.isDemoAccess,
		canApplyInitialResolvedPage,
		contentLocale,
		currentPath,
		currentHeadRevisionId,
		currentSelection,
		normalizedInitialPage,
		services,
	]);

	useEffect(() => {
		if (!access.isDemoAccess) {
			return;
		}

		let cancelled = false;

		const hydrateDemoWorkspaceDashboard = async () => {
			try {
				const nextDashboard = await services.resolveDashboard(
					requestedSelection ?? initialRequestedSelection ?? undefined,
				);

				if (!cancelled) {
					setWorkspaceDashboard(nextDashboard);
				}
			} catch {
				if (!cancelled) {
					setWorkspaceDashboard(null as unknown as WorkspaceDashboard);
				}
			}
		};

		void hydrateDemoWorkspaceDashboard();

		return () => {
			cancelled = true;
		};
	}, [
		access.isDemoAccess,
		initialRequestedSelection,
		requestedSelection,
		services,
	]);

	useEffect(() => {
		services.setRequestLocale(contentLocale);
	}, [contentLocale, services]);

	useEffect(() => {
		if (typeof window === "undefined") {
			return;
		}

		if (window.localStorage.getItem(storage.autosaveKey) === null) {
			window.localStorage.setItem(storage.autosaveKey, "false");
		}
	}, [storage.autosaveKey]);

	useEffect(() => {
		if (typeof window === "undefined") {
			return;
		}

		window.localStorage.setItem(storage.interfaceLocaleKey, interfaceLocale);
	}, [interfaceLocale, storage.interfaceLocaleKey]);

	useEffect(() => {
		const legacyContentLocale = currentSearchParams.get(
			queryKeys.contentLocale,
		);
		const currentMode = currentSearchParams.get("mode");
		const effectiveMode = access.canManage
			? resolvePhotonMode(currentMode, true, "preview")
			: "preview";

		if (!legacyContentLocale) {
			return;
		}

		navigateToPage("replace", currentPath, effectiveMode, {
			baseSearchParams: new URLSearchParams(currentSearchParams.toString()),
			locale: resolvePhotonHostRouteLocale(
				legacyContentLocale,
				routeLocale,
				supportedRouteLocales,
			),
			selection: resolveSelectionForMode(effectiveMode),
		});
	}, [
		access.canManage,
		currentPath,
		currentSearchParams,
		navigateToPage,
		queryKeys.contentLocale,
		resolveSelectionForMode,
		routeLocale,
		supportedRouteLocales,
	]);

	return (
		<PhotonHostSearchParamsProvider
			value={{
				searchParams: currentSearchParams,
				setSearchParamsSnapshot,
			}}
		>
			{auth.renderDialog({
				open: authDialogOpen,
				onOpenChange: setAuthDialogOpen,
				onSuccess: auth.onRefreshSession,
			})}

			{renderChrome({
				dashboard: workspaceDashboard,
				selection: currentSelection,
				readonlyLabel,
				interfaceLocale,
				interfaceLocaleOptions: [...resolvedInterfaceLocaleOptions],
				onInterfaceLocaleChange: setInterfaceLocale,
				panel: workspacePanel,
				workspaceActions,
			})}

			{renderStudio({
				navigationSnapshotKey,
				page: resolvedPage,
				liveMode,
				currentSelection,
				currentWorkspace,
				workspaceDashboard,
				currentHeadRevisionId,
				initialSearchSnapshot: currentSearchParams.toString(),
				browserPreferenceScopeKey,
				initialUiState: initialStudioUiState,
				readonlyLabel,
				draftStorageKey,
				activeSearchHighlight,
				interfaceLocale,
				interfaceLocaleOptions: [...resolvedInterfaceLocaleOptions],
				onInterfaceLocaleChange: setInterfaceLocale,
				workspaceActions,
				workspaceControl:
					workspaceDashboard !== null &&
					typeof workspacePanel === "object" &&
					workspacePanel !== null &&
					"toggle" in workspacePanel &&
					typeof workspacePanel.toggle === "function" &&
					"isOpen" in workspacePanel
						? {
								isOpen: Boolean(workspacePanel.isOpen),
								onToggle: workspacePanel.toggle.bind(workspacePanel),
								shortcutLabel: "Ctrl/Cmd+Shift+.",
							}
						: undefined,
				onRequestAuth: () => {
					if (!auth.userEmail) {
						setAuthDialogOpen(true);
					}
				},
				onModeChange: (mode) =>
					navigateToPage("replace", currentPath, mode, {
						selection: resolveSelectionForMode(mode),
					}),
				onContentLocaleChange: (nextLocale) => {
					if (nextLocale !== contentLocale) {
						emitPhotonLocaleAnalyticsEvent({
							name: "locale_switch",
							locale: nextLocale,
							previousLocale: contentLocale,
							context: { currentPath },
						});
					}
					navigateToPage("replace", currentPath, liveMode, {
						locale: nextLocale,
						selection: resolveSelectionForMode(liveMode),
					});
				},
				onOpenPage: (page, context) => {
					if (!page.canOpen) {
						return;
					}

					navigateToPage(
						"push",
						page.navigationRoute ?? page.route,
						context.mode,
						{
							selection: resolveSelectionForMode(context.mode),
						},
					);
				},
				onNavigateToRoute: (route) =>
					navigateToPage("replace", route, liveMode, {
						selection:
							currentSelection === null
								? undefined
								: { ...currentSelection, revisionId: null },
					}),
				onRefresh: () => router.refresh(),
				i18n,
			})}
		</PhotonHostSearchParamsProvider>
	);
};
