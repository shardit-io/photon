"use client";

import type {
	PhotonWorkspaceDashboard,
	PhotonWorkspaceManualResolution,
	PhotonWorkspaceMergePreview,
	PhotonWorkspaceSelection,
} from "../api/photon-workspace.models";
import type { PhotonWorkspaceService } from "../api/photon-workspace.service";
import type {
	PhotonWorkspaceCreateProfileInput,
	PhotonWorkspaceMergeHeadExpectation,
	PhotonWorkspaceMergeStrategy,
} from "../api/photon-workspace.types";
import type { usePhotonWorkspacePanel } from "../host/workspace-panel";
import type { PhotonSdkProfileSources } from "../sdk-types";
import { PhotonWorkspaceContent } from "./photon-workspace-content";
import { WorkspacePanelFrame } from "./workspace-panel/workspace-panel-frame";

export type PhotonWorkspaceChromeProps = {
	canManage: boolean;
	dashboard: null | PhotonWorkspaceDashboard;
	selection: null | PhotonWorkspaceSelection;
	panel: ReturnType<typeof usePhotonWorkspacePanel>;
	readonlyLabel: string | null;
	workspaceService: PhotonWorkspaceService;
	interfaceLocale: string;
	interfaceLocaleOptions: Array<{ code: string; label: string }>;
	profileSources?: PhotonSdkProfileSources;
	onInterfaceLocaleChange: (locale: string) => void;
	onSelectionChange: (
		selection: PhotonWorkspaceSelection,
	) => void | Promise<void>;
	onActivateProfile: (profileId: string) => Promise<void>;
	onToggleMainBranchLock: (profileId: string, locked: boolean) => Promise<void>;
	onCreateBranch: (input: {
		profileId: string;
		name: string;
		fromRevisionId?: string;
	}) => Promise<void>;
	onCreateProfile: (
		input: PhotonWorkspaceCreateProfileInput,
	) => Promise<void>;
	onPreviewMerge: (
		sourceBranch: string,
		targetBranch: string,
		strategy: PhotonWorkspaceMergeStrategy,
		manualResolutions?: Record<string, PhotonWorkspaceManualResolution>,
	) => Promise<PhotonWorkspaceMergePreview>;
	onApplyMerge: (
		sourceBranch: string,
		targetBranch: string,
		strategy: PhotonWorkspaceMergeStrategy,
		manualResolutions: Record<string, PhotonWorkspaceManualResolution>,
		headExpectation?: PhotonWorkspaceMergeHeadExpectation,
	) => Promise<void>;
};

export const PhotonWorkspaceChrome = ({
	canManage,
	dashboard,
	selection,
	panel,
	readonlyLabel,
	workspaceService,
	interfaceLocale,
	interfaceLocaleOptions,
	profileSources,
	onInterfaceLocaleChange,
	onSelectionChange,
	onActivateProfile,
	onToggleMainBranchLock,
	onCreateBranch,
	onCreateProfile,
	onPreviewMerge,
	onApplyMerge,
}: PhotonWorkspaceChromeProps) => {
	if (!canManage) {
		return null;
	}

	const profile = dashboard?.profile ?? null;
	const description = profile ? (
		<>
			{profile.source.type}
			{profile.sourceLabel ? ` from ${profile.sourceLabel}` : ""}
		</>
	) : (
		<>
			Create an editable website profile from a preset, immutable template,
			blank canvas or cloned profile.
		</>
	);

	return (
		<>
			{dashboard && panel.isOpen ? (
				<WorkspacePanelFrame
					rect={panel.rect}
					isDragging={panel.isDragging}
					isResizing={panel.isResizing}
					title={profile?.name ?? "Website profiles"}
					description={description}
					badge={
						profile ? (
							<span
								className={`rounded-full px-3 py-1 text-xs font-semibold ${
									dashboard.activeWorkspace?.ref.profileId === profile.id
										? "bg-emerald-100 text-emerald-700"
										: "bg-slate-100 text-slate-600"
								}`}
								data-testid="photon-workspace-active-badge"
							>
								{dashboard.activeWorkspace?.ref.profileId === profile.id
									? "Active"
									: "Inactive"}
							</span>
						) : undefined
					}
					onClose={panel.close}
					onDragStart={panel.beginDrag}
					onResizeStart={panel.beginResize}
					topActions={
						<div className="flex items-center gap-2">
							<div className="flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 p-1">
								{interfaceLocaleOptions.map((locale) => (
									<button
										type="button"
										key={locale.code}
										className={`rounded-full px-3 py-2 text-xs font-semibold uppercase transition ${
											locale.code === interfaceLocale
												? "bg-slate-950 text-white"
												: "text-slate-600 hover:bg-white hover:text-slate-950"
										}`}
										onClick={() => onInterfaceLocaleChange(locale.code)}
										data-testid={`photon-workspace-interface-locale-${locale.code}`}
									>
										{locale.label}
									</button>
								))}
							</div>
							{readonlyLabel ? (
								<span
									className="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-700"
									data-testid="photon-workspace-readonly-badge"
								>
									{readonlyLabel}
								</span>
							) : null}
						</div>
					}
				>
					<PhotonWorkspaceContent
						dashboard={dashboard}
						selection={selection}
						readonlyLabel={readonlyLabel}
						workspaceService={workspaceService}
						interfaceLocale={interfaceLocale}
						interfaceLocaleOptions={interfaceLocaleOptions}
						profileSources={profileSources}
						onInterfaceLocaleChange={onInterfaceLocaleChange}
						onSelectionChange={onSelectionChange}
						onActivateProfile={onActivateProfile}
						onToggleMainBranchLock={onToggleMainBranchLock}
						onCreateBranch={onCreateBranch}
						onCreateProfile={onCreateProfile}
						onPreviewMerge={onPreviewMerge}
						onApplyMerge={onApplyMerge}
						variant="panel"
					/>
				</WorkspacePanelFrame>
			) : null}
		</>
	);
};
