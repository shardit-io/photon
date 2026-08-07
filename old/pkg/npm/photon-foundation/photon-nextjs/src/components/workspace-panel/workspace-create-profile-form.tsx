"use client";

import {
	baseDesignTemplates,
	baseProfileStarterPresets,
} from "@init/photon-base-kit";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import type { PhotonWorkspaceDashboard } from "../../api/photon-workspace.models";
import type { PhotonWorkspaceService } from "../../api/photon-workspace.service";
import type { PhotonWorkspaceCreateProfileInput } from "../../api/photon-workspace.types";
import type {
	PhotonSdkDesignTemplateOption,
	PhotonSdkProfileSources,
	PhotonSdkProfileStarterPresetOption,
} from "../../sdk-types";

type ProfileSourceMode = "blank" | "clone-profile" | "preset" | "template";

const resolveSuggestedProfileName = ({
	profileSourceMode,
	presetSourceId,
	templateSourceId,
	cloneSourceId,
	dashboard,
	profileSources,
}: {
	profileSourceMode: ProfileSourceMode;
	presetSourceId: string;
	templateSourceId: string;
	cloneSourceId: string;
	dashboard: PhotonWorkspaceDashboard;
	profileSources: ResolvedProfileSources;
}) => {
	if (profileSourceMode === "preset") {
		return (
			profileSources.presets.find((preset) => preset.id === presetSourceId)
				?.label ?? "Starter Profile"
		);
	}

	if (profileSourceMode === "template") {
		const template = profileSources.templates.find(
			(candidate) => candidate.id === templateSourceId,
		);

		return template ? `${template.label} Profile` : "Template Profile";
	}

	if (profileSourceMode === "clone-profile") {
		const cloneSource = dashboard.profiles.find(
			(candidate) => candidate.id === cloneSourceId,
		);

		return cloneSource ? `${cloneSource.name} Copy` : "Cloned Profile";
	}

	return "Blank Profile";
};

type WorkspaceCreateProfileFormProps = {
	dashboard: PhotonWorkspaceDashboard;
	workspaceService: PhotonWorkspaceService;
	profileSources?: PhotonSdkProfileSources;
	onCreateProfile: (
		input: PhotonWorkspaceCreateProfileInput,
	) => Promise<void>;
};

type ResolvedProfileSources = {
	presets: PhotonSdkProfileStarterPresetOption[];
	templates: PhotonSdkDesignTemplateOption[];
};

const resolveProfileSources = (
	profileSources?: PhotonSdkProfileSources,
): ResolvedProfileSources => ({
	presets: [...baseProfileStarterPresets, ...(profileSources?.presets ?? [])],
	templates: [...baseDesignTemplates, ...(profileSources?.templates ?? [])],
});

export const WorkspaceCreateProfileForm = ({
	dashboard,
	workspaceService,
	profileSources: profileSourcesInput,
	onCreateProfile,
}: WorkspaceCreateProfileFormProps) => {
	const profileSources = useMemo(
		() => resolveProfileSources(profileSourcesInput),
		[profileSourcesInput],
	);
	const [profileName, setProfileName] = useState("");
	const [profileSourceMode, setProfileSourceMode] =
		useState<ProfileSourceMode>("preset");
	const [presetSourceId, setPresetSourceId] = useState<string>(
		profileSources.presets[0]?.id ?? "aurora-current",
	);
	const [templateSourceId, setTemplateSourceId] = useState<string>(
		profileSources.templates[0]?.id ?? "paper-flow-template",
	);
	const [cloneSourceId, setCloneSourceId] = useState("");
	const [cloneSourceRevisionId, setCloneSourceRevisionId] = useState("");
	const [cloneSourceHistory, setCloneSourceHistory] = useState<
		PhotonWorkspaceDashboard["history"]
	>([]);
	const [isLoadingCloneSourceHistory, setIsLoadingCloneSourceHistory] =
		useState(false);
	const [activateOnCreate, setActivateOnCreate] = useState(true);
	const [isCreatingProfile, setIsCreatingProfile] = useState(false);
	const suggestedProfileName = useMemo(
		() =>
			resolveSuggestedProfileName({
				profileSourceMode,
				presetSourceId,
				templateSourceId,
				cloneSourceId,
				dashboard,
				profileSources,
			}),
		[
			cloneSourceId,
			dashboard,
			profileSources,
			presetSourceId,
			profileSourceMode,
			templateSourceId,
		],
	);
	const lastSuggestedProfileNameRef = useRef(suggestedProfileName);
	const effectiveProfileName = profileName.trim() || suggestedProfileName;
	const canCreateProfile =
		!isCreatingProfile &&
		effectiveProfileName.trim() !== "" &&
		(profileSourceMode !== "clone-profile" ||
			(cloneSourceId !== "" &&
				cloneSourceRevisionId !== "" &&
				!isLoadingCloneSourceHistory));

	useEffect(() => {
		if (!cloneSourceId && dashboard.profiles.length > 0) {
			setCloneSourceId(dashboard.profiles[0]?.id ?? "");
		}
	}, [cloneSourceId, dashboard.profiles]);

	useEffect(() => {
		if (profileSourceMode !== "clone-profile" || !cloneSourceId) {
			setCloneSourceHistory([]);
			setCloneSourceRevisionId("");
			setIsLoadingCloneSourceHistory(false);
			return;
		}

		const sourceProfile = dashboard.profiles.find(
			(candidate) => candidate.id === cloneSourceId,
		);
		let isCancelled = false;
		setIsLoadingCloneSourceHistory(true);

		void workspaceService
			.resolveDashboard({
				profileId: cloneSourceId,
				branch: sourceProfile?.activeBranch ?? "main",
				revisionId: null,
			})
			.then((sourceDashboard) => {
				if (isCancelled) {
					return;
				}

				const nextHistory = sourceDashboard.history;
				const fallbackRevisionId =
					sourceDashboard.branch?.headRevisionId ?? nextHistory[0]?.id ?? "";
				setCloneSourceHistory(nextHistory);
				setCloneSourceRevisionId((current) =>
					nextHistory.some((revision) => revision.id === current)
						? current
						: fallbackRevisionId,
				);
			})
			.catch(() => {
				if (isCancelled) {
					return;
				}

				setCloneSourceHistory([]);
				setCloneSourceRevisionId("");
			})
			.finally(() => {
				if (!isCancelled) {
					setIsLoadingCloneSourceHistory(false);
				}
			});

		return () => {
			isCancelled = true;
		};
	}, [cloneSourceId, dashboard.profiles, profileSourceMode]);

	useEffect(() => {
		setProfileName((current) => {
			if (
				current.trim() === "" ||
				current.trim() === lastSuggestedProfileNameRef.current.trim()
			) {
				return suggestedProfileName;
			}

			return current;
		});
		lastSuggestedProfileNameRef.current = suggestedProfileName;
	}, [suggestedProfileName]);

	return (
		<form
			className="rounded-2xl border border-slate-200 p-3"
			onSubmit={async (event) => {
				event.preventDefault();

				if (!canCreateProfile) {
					return;
				}

				setIsCreatingProfile(true);

				try {
					await onCreateProfile({
						name: effectiveProfileName.trim(),
						activate: activateOnCreate,
						source:
							profileSourceMode === "preset"
								? { type: "preset", sourceId: presetSourceId }
								: profileSourceMode === "template"
									? { type: "template", sourceId: templateSourceId }
									: profileSourceMode === "clone-profile"
										? {
												type: "clone-profile",
												sourceId: cloneSourceId,
												sourceRevisionId: cloneSourceRevisionId,
											}
										: { type: "blank" },
					});
					setProfileName("");
				} catch (error) {
					toast.error(
						error instanceof Error ? error.message : "Profile creation failed.",
					);
				} finally {
					setIsCreatingProfile(false);
				}
			}}
		>
			<p className="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">
				Create profile
			</p>
			<input
				value={profileName}
				onChange={(event) => setProfileName(event.target.value)}
				placeholder="Profile name"
				className="w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm"
				data-testid="photon-create-profile-name"
			/>
			<select
				value={profileSourceMode}
				onChange={(event) =>
					setProfileSourceMode(event.target.value as ProfileSourceMode)
				}
				className="mt-2 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm"
				data-testid="photon-create-profile-source-mode"
			>
				<option value="preset">Design preset</option>
				<option value="template">Design template</option>
				<option value="blank">Blank profile</option>
				<option value="clone-profile">Clone profile</option>
			</select>
			{profileSourceMode === "preset" ? (
				<select
					value={presetSourceId}
					onChange={(event) => setPresetSourceId(event.target.value)}
					className="mt-2 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm"
					data-testid="photon-create-profile-preset"
				>
					{profileSources.presets.map((preset) => (
						<option key={preset.id} value={preset.id}>
							{preset.label}
						</option>
					))}
				</select>
			) : null}
			{profileSourceMode === "template" ? (
				<select
					value={templateSourceId}
					onChange={(event) => setTemplateSourceId(event.target.value)}
					className="mt-2 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm"
					data-testid="photon-create-profile-template"
				>
					{profileSources.templates.map((template) => (
						<option key={template.id} value={template.id}>
							{template.label}
						</option>
					))}
				</select>
			) : null}
			{profileSourceMode === "clone-profile" ? (
				<>
					<select
						value={cloneSourceId}
						onChange={(event) => setCloneSourceId(event.target.value)}
						className="mt-2 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm"
						data-testid="photon-create-profile-clone"
					>
						{dashboard.profiles.map((candidate) => (
							<option key={candidate.id} value={candidate.id}>
								{candidate.name}
							</option>
						))}
					</select>
					<select
						value={cloneSourceRevisionId}
						onChange={(event) => setCloneSourceRevisionId(event.target.value)}
						className="mt-2 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm"
						data-testid="photon-create-profile-clone-revision"
						disabled={
							isLoadingCloneSourceHistory || cloneSourceHistory.length === 0
						}
					>
						{isLoadingCloneSourceHistory ? (
							<option value="">Loading revisions...</option>
						) : cloneSourceHistory.length > 0 ? (
							cloneSourceHistory.map((revision) => (
								<option key={revision.id} value={revision.id}>
									{`${revision.branch} • ${revision.message}`}
								</option>
							))
						) : (
							<option value="">No revisions available</option>
						)}
					</select>
				</>
			) : null}
			<label className="mt-3 flex items-center gap-2 text-sm text-slate-600">
				<input
					type="checkbox"
					checked={activateOnCreate}
					onChange={(event) => setActivateOnCreate(event.target.checked)}
				/>
				Activate after creation
			</label>
			<button
				type="submit"
				className="mt-3 w-full rounded-2xl bg-slate-950 px-3 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
				disabled={!canCreateProfile}
				data-testid="photon-create-profile-submit"
			>
				{isCreatingProfile ? "Creating profile..." : "Create profile"}
			</button>
		</form>
	);
};
