"use client";

import { PhotonProvider } from "../../context/photon-context";
import type { PhotonStudioProps } from "../types";
import { PhotonStudioInner } from "./photon-studio-inner";

export const PhotonStudio = ({
	initialDocument,
	initialResources,
	initialPageSettings,
	initialSite,
	registry,
	workspace,
	capabilities,
	collaboration,
	metadataBaseline,
	history,
	branchPolicy,
	mergePreview,
	canManage,
	initialMode = "preview",
	draftStorageKey,
	autosaveStorageKey,
	currentPage,
	pages,
	onRequestAuth,
	requestAuthAction,
	onLogout,
	onContentLocaleChange,
	onInterfaceLocaleChange,
	onModeChange,
	onSiteSettingChange,
	onSaveDocument,
	onOpenPage,
	onCreatePage,
	initialSearchSnapshot,
	initialUiState,
	browserPreferenceScopeKey,
	documentBodyUploadUrl,
	documentBodyUploadHeaders,
	onUploadMedia,
	onSearch,
	navigate,
	prefetch,
	activeSearchHighlight,
	linkComponent,
	linkFactory,
	siteFrameExtensions,
	siteFrameContributionRegistry,
	accountTabs,
		interactionSurfaces,
		interactionActions,
		interactionGuards,
		interactionGuardEvaluators,
		interactionSurfaceRenderers,
		componentLibraryUsageProvider,
	i18n,
	hydrateModePreference = true,
	showInterfaceLocaleControl = true,
	workspaceControl,
	title = "Live website editing framework",
	description = "Package-level studio shell with inline content editing, builder chrome and installable kit support.",
	renderContentNotice,
	siteSettingsSubtabs,
}: PhotonStudioProps) => {
	return (
		<PhotonProvider
			initialDocument={initialDocument}
			initialResources={initialResources}
			initialPageSettings={initialPageSettings}
			initialSite={initialSite}
			registry={registry}
			workspace={workspace}
			capabilities={capabilities}
			initialMode={initialMode}
			isAdmin={canManage}
			uploadMedia={onUploadMedia}
			searchSite={onSearch}
			requestAuth={onRequestAuth}
			requestAuthAction={requestAuthAction}
			navigate={navigate}
			prefetch={prefetch}
			linkComponent={linkComponent}
			linkFactory={linkFactory}
			siteFrameExtensions={siteFrameExtensions}
			siteFrameContributionRegistry={siteFrameContributionRegistry}
			accountTabs={accountTabs}
				interactionSurfaces={interactionSurfaces}
				interactionActions={interactionActions}
				interactionGuards={interactionGuards}
				interactionGuardEvaluators={interactionGuardEvaluators}
				interactionSurfaceRenderers={interactionSurfaceRenderers}
			i18n={i18n}
		>
			<PhotonStudioInner
				initialDocument={initialDocument}
				initialResources={initialResources}
				initialPageSettings={initialPageSettings}
				initialSite={initialSite}
				workspace={workspace}
				capabilities={capabilities}
				collaboration={collaboration}
				metadataBaseline={metadataBaseline}
				history={history}
				branchPolicy={branchPolicy}
				mergePreview={mergePreview}
				canManage={Boolean(canManage)}
				initialMode={initialMode}
				draftStorageKey={draftStorageKey}
				autosaveStorageKey={autosaveStorageKey}
				currentPage={currentPage}
				pages={pages}
				onRequestAuth={onRequestAuth}
				onLogout={onLogout}
				onContentLocaleChange={onContentLocaleChange}
				onInterfaceLocaleChange={onInterfaceLocaleChange}
				onModeChange={onModeChange}
				onSiteSettingChange={onSiteSettingChange}
				onSaveDocument={onSaveDocument}
				onOpenPage={onOpenPage}
				onCreatePage={onCreatePage}
				initialSearchSnapshot={initialSearchSnapshot}
				initialUiState={initialUiState}
				browserPreferenceScopeKey={browserPreferenceScopeKey}
				documentBodyUploadUrl={documentBodyUploadUrl}
				documentBodyUploadHeaders={documentBodyUploadHeaders}
				activeSearchHighlight={activeSearchHighlight}
				hydrateModePreference={hydrateModePreference}
				showInterfaceLocaleControl={showInterfaceLocaleControl}
				workspaceControl={workspaceControl}
				title={title ?? "Live website editing framework"}
				description={
					description ??
					"Package-level studio shell with inline content editing, builder chrome and installable kit support."
				}
					renderContentNotice={renderContentNotice}
					siteSettingsSubtabs={siteSettingsSubtabs}
					componentLibraryUsageProvider={componentLibraryUsageProvider}
				/>
		</PhotonProvider>
	);
};
