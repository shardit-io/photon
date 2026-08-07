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
import type { PhotonSdkProfileSources } from "../sdk-types";
import { WorkspaceMergeSection } from "./workspace-panel/workspace-merge-section";
import { WorkspaceProfileSections } from "./workspace-panel/workspace-profile-sections";
import {
	PHOTON_MODE_SHORTCUT_LABEL,
	PHOTON_WORKSPACE_SHORTCUT_LABEL,
} from "./workspace-shortcuts";

type PhotonWorkspaceContentProps = {
	dashboard: PhotonWorkspaceDashboard;
	selection: null | PhotonWorkspaceSelection;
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
	variant: "panel" | "settings";
};

const getWorkspaceDescription = (
	dashboard: PhotonWorkspaceDashboard,
) => {
	const profile = dashboard.profile ?? null;

	return profile ? (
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
};

const PhotonWorkspaceLocalePills = ({
	interfaceLocale,
	interfaceLocaleOptions,
	onInterfaceLocaleChange,
}: {
	interfaceLocale: string;
	interfaceLocaleOptions: Array<{ code: string; label: string }>;
	onInterfaceLocaleChange: (locale: string) => void;
}) => (
	<div className="flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 p-1">
		{interfaceLocaleOptions.map((locale) => (
			<button
				type="button"
				key={locale.code}
				className={`cursor-pointer rounded-full px-3 py-2 text-xs font-semibold uppercase transition ${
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
);

export const PhotonWorkspaceContent = ({
	dashboard,
	selection,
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
	variant,
}: PhotonWorkspaceContentProps) => {
	const profile = dashboard.profile ?? null;
	const description = getWorkspaceDescription(dashboard);

	return (
		<div className="space-y-3">
			{variant === "settings" ? (
				<div className="rounded-[24px] border border-slate-200 bg-slate-50/90 px-4 py-4">
					<div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
						<div className="min-w-0">
							<div className="text-[11px] uppercase tracking-[0.28em] text-slate-500">
								Workspace
							</div>
							<div className="mt-3 text-xl font-semibold tracking-[-0.04em] text-slate-950">
								{profile?.name ?? "Website profiles"}
							</div>
							<div className="mt-2 text-sm leading-7 text-slate-600">
								{description}
							</div>
							<div className="mt-3 flex flex-wrap items-center gap-2">
								<span
									className={`rounded-full px-3 py-1 text-xs font-semibold ${
										profile &&
										dashboard.activeWorkspace?.ref.profileId === profile.id
											? "bg-emerald-100 text-emerald-700"
											: "bg-slate-100 text-slate-600"
									}`}
									data-testid="photon-workspace-settings-active-badge"
								>
									{profile &&
									dashboard.activeWorkspace?.ref.profileId === profile.id
										? "Active"
										: "Inactive"}
								</span>
								{readonlyLabel ? (
									<span
										className="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-700"
										data-testid="photon-workspace-readonly-badge"
									>
										{readonlyLabel}
									</span>
								) : null}
							</div>
						</div>
						<PhotonWorkspaceLocalePills
							interfaceLocale={interfaceLocale}
							interfaceLocaleOptions={interfaceLocaleOptions}
							onInterfaceLocaleChange={onInterfaceLocaleChange}
						/>
					</div>
				</div>
			) : null}

			<div className="rounded-2xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm text-slate-600">
				<div className="flex flex-wrap items-center gap-2 text-xs uppercase tracking-[0.22em] text-slate-500">
					<span>Shortcuts</span>
					<span className="rounded-full border border-slate-200 bg-white px-2 py-1 text-[10px] tracking-[0.2em] text-slate-600">
						{PHOTON_WORKSPACE_SHORTCUT_LABEL}
					</span>
					<span className="rounded-full border border-slate-200 bg-white px-2 py-1 text-[10px] tracking-[0.2em] text-slate-600">
						{PHOTON_MODE_SHORTCUT_LABEL}
					</span>
				</div>
				<p className="mt-2">
					{variant === "settings"
						? "Manage profiles, branches and merges from the settings surface. The floating workspace panel remains available from the dock when you want a detachable view."
						: "Use the dock selector or shortcuts to change mode. Workspace visibility is independent, and this panel can be dragged or resized without affecting the page surface."}
				</p>
			</div>

			<WorkspaceProfileSections
				dashboard={dashboard}
				selection={selection}
				readonlyLabel={readonlyLabel}
				workspaceService={workspaceService}
				profileSources={profileSources}
				onSelectionChange={onSelectionChange}
				onActivateProfile={onActivateProfile}
				onToggleMainBranchLock={onToggleMainBranchLock}
				onCreateBranch={onCreateBranch}
				onCreateProfile={onCreateProfile}
			/>

			<WorkspaceMergeSection
				dashboard={dashboard}
				selection={selection}
				onPreviewMerge={onPreviewMerge}
				onApplyMerge={onApplyMerge}
			/>
		</div>
	);
};
