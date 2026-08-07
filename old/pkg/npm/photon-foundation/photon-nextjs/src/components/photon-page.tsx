"use client";

import type { PhotonI18nValue } from "@init/photon";
import { coerceInterfaceLocale } from "@init/photon/shared";
import { resolvePhotonMode } from "@init/photon/sdk";
import { useMemo } from "react";
import type { PhotonWorkspaceDashboard } from "../api/photon-workspace.models";
import {
	getPhotonDraftStorageKey,
	PHOTON_AUTOSAVE_STORAGE_KEY,
	PHOTON_CONTENT_LOCALE_PARAM,
	PHOTON_INTERFACE_LOCALE_STORAGE_KEY,
} from "../constants";
import { normalizePhotonSdkResolvedPage } from "../helpers/page-helpers";
import {
	usePhotonHostShortcuts,
	usePhotonWorkspacePanel,
	type PhotonHostPageProps,
} from "../host";
import { PhotonHostPage } from "../host/client";
import type { PhotonSdkPageProps } from "../sdk-types";
import {
	usePhotonWorkspaceActions,
	type PhotonWorkspaceActions,
} from "./use-photon-workspace-actions";
import { PhotonStudioSurface } from "./photon-studio-surface";
import { PhotonWorkspaceChrome } from "./photon-workspace-chrome";

const normalizeWorkspaceSelection = (
	selection:
		| null
		| undefined
		| {
				profileId: string;
				branch: string;
				revisionId?: null | string;
		  },
) =>
	selection
		? {
				profileId: selection.profileId,
				branch: selection.branch,
				revisionId: selection.revisionId ?? null,
			}
		: null;

const normalizeWorkspaceSelectionInput = (
	selection:
		| null
		| undefined
		| Partial<{
				profileId: string;
				branch: string;
				revisionId?: null | string;
		  }>,
) =>
	selection
		? {
				...(selection.profileId ? { profileId: selection.profileId } : {}),
				...(selection.branch ? { branch: selection.branch } : {}),
				revisionId: selection.revisionId ?? null,
			}
		: null;

export const PhotonNextjsPage = <
	I18nValue extends PhotonI18nValue,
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
	auth,
	access,
	router,
	services,
	studio,
	storage,
	queryKeys,
	navigation,
	supportedRouteLocales,
	createProfileTree,
	profileSources,
	interfaceLocaleOptions,
}: PhotonSdkPageProps<I18nValue>) => {
	const resolvedQueryKeys = queryKeys ?? {
		contentLocale: PHOTON_CONTENT_LOCALE_PARAM,
		profile: "photonProfile",
		branch: "photonBranch",
		revision: "photonRevision",
	};
	// Memoize the services facade. The inner closures (`resolvePage`,
	// `resolveDashboard`) used to be recreated on every render, which made
	// the `services` prop a fresh reference each time. Inside the host,
	// `services` is part of multiple effect dependency arrays — every render
	// retriggered `hydrateResolvedPage` and the workspace-dashboard sync,
	// which in turn fanned out a wave of `pages/resolve` calls that the next
	// wave promptly cancelled. Locking the facade to the underlying service
	// references stops the cascade.
	const hostServices = useMemo(
		() => ({
			resolvePage: async (
				path: Parameters<typeof services.pageService.resolvePage>[0],
				input: Parameters<typeof services.pageService.resolvePage>[1],
			) => {
				const resolved = await services.pageService.resolvePage(path, input);
				const { workspace, capabilities, ...page } = resolved;

				return {
					...page,
					...(workspace ? { workspace } : {}),
					...(capabilities ? { capabilities } : {}),
				};
			},
			resolveDashboard: (
				selection: Parameters<
					typeof services.workspaceService.resolveDashboard
				>[0],
			) => services.workspaceService.resolveDashboard(selection),
			setRequestLocale: services.setRequestLocale,
		}),
		[services.pageService, services.workspaceService, services.setRequestLocale],
	);
	// `normalizePhotonSdkResolvedPage` returns a new object every call, so
	// without memoization the host receives a fresh `initialPage` reference
	// on every render. That cascades into `normalizedInitialPage` →
	// `hydrateResolvedPage` effect → another wave of `pages/resolve` calls.
	const normalizedInitialPage = useMemo(
		() => normalizePhotonSdkResolvedPage(initialPage),
		[initialPage],
	);
	const hostPageProps: PhotonHostPageProps<
		I18nValue,
		null | PhotonWorkspaceDashboard,
		ReturnType<typeof usePhotonWorkspacePanel>,
		PhotonWorkspaceActions
	> = {
		initialPage: normalizedInitialPage,
		initialWorkspaceDashboard,
		initialRequestedSelection,
		initialSearchSnapshot,
		initialStudioUiState,
		initialMode: resolvePhotonMode(
			initialMode,
			access.canManage,
			initialMode,
		),
		currentPath,
		routeLocale,
		contentLocale,
		adminPathPrefix: navigation?.adminPathPrefix,
		access,
		auth,
		services: hostServices,
		router,
		...(interfaceLocaleOptions ? { interfaceLocaleOptions } : {}),
		renderChrome: ({
			dashboard,
			selection,
			readonlyLabel,
			interfaceLocale,
			interfaceLocaleOptions,
			onInterfaceLocaleChange,
			panel,
			workspaceActions,
		}) => (
			<PhotonWorkspaceChrome
				canManage={access.canManage}
				dashboard={dashboard}
				selection={normalizeWorkspaceSelection(selection)}
				panel={panel}
				readonlyLabel={readonlyLabel}
				workspaceService={services.workspaceService}
				interfaceLocale={interfaceLocale}
				interfaceLocaleOptions={interfaceLocaleOptions}
				profileSources={profileSources}
				onInterfaceLocaleChange={(locale) =>
					onInterfaceLocaleChange(
						coerceInterfaceLocale(locale, {
							supported: interfaceLocaleOptions.map((option) => option.code),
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
			/>
		),
		renderStudio: (studioInput) => {
			const studioRuntimeInput = studioInput as typeof studioInput & {
				interfaceLocaleOptions: Array<{ code: string; label: string }>;
				onInterfaceLocaleChange: (locale: string) => void;
				workspaceActions: PhotonWorkspaceActions;
				workspaceControl?: Parameters<
					typeof PhotonStudioSurface
				>[0]["workspaceControl"];
			};

			return (
				<PhotonStudioSurface
					navigationSnapshotKey={studioInput.navigationSnapshotKey}
					page={studioInput.page}
					canManage={access.canManage}
					isDemoAccess={access.isDemoAccess}
					userEmail={auth.userEmail}
					liveMode={studioInput.liveMode}
					currentWorkspace={studioInput.currentWorkspace}
					workspaceDashboard={studioInput.workspaceDashboard}
					draftStorageKey={studioInput.draftStorageKey}
					initialSearchSnapshot={studioInput.initialSearchSnapshot}
					browserPreferenceScopeKey={
						studioInput.browserPreferenceScopeKey
					}
					initialUiState={studioInput.initialUiState}
					currentPath={currentPath}
					contentLocale={contentLocale}
					currentSelection={normalizeWorkspaceSelection(
						studioInput.currentSelection,
					)}
					currentHeadRevisionId={studioInput.currentHeadRevisionId}
					readonlyLabel={studioInput.readonlyLabel}
					i18n={studioInput.i18n}
					linkComponent={studio.linkComponent}
					linkFactory={studio.linkFactory}
					prefetch={studio.prefetch}
					siteFrameExtensions={studio.siteFrameExtensions}
					siteFrameContributionRegistry={studio.siteFrameContributionRegistry}
					accountTabs={studio.accountTabs}
					interactionSurfaces={studio.interactionSurfaces}
					interactionActions={studio.interactionActions}
					interactionGuards={studio.interactionGuards}
					interactionGuardEvaluators={studio.interactionGuardEvaluators}
					interactionSurfaceRenderers={studio.interactionSurfaceRenderers}
					versionedState={studio.versionedState}
					versionedStateTransport={studio.versionedStateTransport}
					requestAuthAction={studio.requestAuthAction}
					queryKeys={resolvedQueryKeys}
					navigation={navigation}
					activeSearchHighlight={studioInput.activeSearchHighlight}
					interfaceLocale={studioInput.interfaceLocale}
					interfaceLocaleOptions={studioRuntimeInput.interfaceLocaleOptions}
					profileSources={profileSources}
					onInterfaceLocaleChange={studioRuntimeInput.onInterfaceLocaleChange}
					workspaceActions={studioRuntimeInput.workspaceActions}
					workspaceControl={studioRuntimeInput.workspaceControl}
					onRequestAuth={studioInput.onRequestAuth}
					onLogout={() => void auth.onLogout({ redirectTo: null })}
					onModeChange={studioInput.onModeChange}
					onContentLocaleChange={studioInput.onContentLocaleChange}
					onOpenPage={studioInput.onOpenPage}
					onNavigateToRoute={studioInput.onNavigateToRoute}
					onRefresh={studioInput.onRefresh}
					pageService={services.pageService}
					workspaceService={services.workspaceService}
					registry={studio.registry}
				/>
			);
		},
		createI18n: studio.createI18n,
		storage: storage ?? {
			autosaveKey: PHOTON_AUTOSAVE_STORAGE_KEY,
			interfaceLocaleKey: PHOTON_INTERFACE_LOCALE_STORAGE_KEY,
			createDraftStorageKey: ({
				currentPath,
				contentLocale,
				selection,
				currentHeadRevisionId,
			}) =>
				`${getPhotonDraftStorageKey(currentPath, contentLocale)}:${selection?.profileId ?? "default"}:${selection?.branch ?? "main"}:${selection?.revisionId ?? "head"}:${currentHeadRevisionId ?? "unknown-head"}`,
		},
		queryKeys: resolvedQueryKeys,
		supportedRouteLocales,
		useWorkspacePanel: usePhotonWorkspacePanel,
		useWorkspaceActions: ({
			contentLocale,
			currentSelection,
			workspaceDashboard,
			setWorkspaceDashboard,
			updateWorkspaceSelection,
			refreshWorkspaceDashboard,
		}) =>
			usePhotonWorkspaceActions({
				contentLocale,
				currentSelection: normalizeWorkspaceSelection(currentSelection),
				workspaceDashboard,
				setWorkspaceDashboard,
				updateWorkspaceSelection: (selection) =>
					updateWorkspaceSelection(
						normalizeWorkspaceSelection(selection) ?? selection,
					),
				refreshWorkspaceDashboard: async (selection) =>
					refreshWorkspaceDashboard(
						normalizeWorkspaceSelectionInput(selection),
					),
				workspaceService: services.workspaceService,
				createProfileTree,
				seedInteractionSurfaces:
					studio.interactionSurfaces ?? undefined,
			}),
		useShortcuts: usePhotonHostShortcuts,
	};

	return <PhotonHostPage {...hostPageProps} />;
};
