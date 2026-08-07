"use client";

import { baseProfileStarterPresets } from "@init/photon-base-kit";
import { useMemo, useState } from "react";
import type { PhotonSdkProfileSources } from "../../sdk-types";

type WorkspacePresetSectionProps = {
	currentPresetId: null | string;
	canCommit: boolean;
	profileSources?: PhotonSdkProfileSources;
	onCommitPreset: (presetId: string) => Promise<void>;
};

const resolvePresetOptions = (
	profileSources?: PhotonSdkProfileSources,
) => [...baseProfileStarterPresets, ...(profileSources?.presets ?? [])];

const resolvePresetLabel = (
	presetId: null | string,
	profileSources?: PhotonSdkProfileSources,
) =>
	resolvePresetOptions(profileSources).find((preset) => preset.id === presetId)
		?.label ?? (presetId ? "Custom" : "Unset");

export const WorkspacePresetSection = ({
	currentPresetId,
	canCommit,
	profileSources,
	onCommitPreset,
}: WorkspacePresetSectionProps) => {
	const presetOptions = useMemo(
		() => resolvePresetOptions(profileSources),
		[profileSources],
	);
	const [selectedPresetId, setSelectedPresetId] = useState(
		currentPresetId ?? presetOptions[0]?.id ?? "aurora-current",
	);
	const currentPresetLabel = useMemo(
		() => resolvePresetLabel(currentPresetId, profileSources),
		[currentPresetId, profileSources],
	);

	return (
		<div className="rounded-2xl border border-slate-200 p-3">
			<div className="flex items-center justify-between gap-3">
				<div>
					<p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">
						Preset commit
					</p>
					<p
						className="mt-1 text-sm font-semibold text-slate-900"
						data-testid="photon-workspace-current-preset"
					>
						{currentPresetLabel}
					</p>
				</div>
				<span className="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-600">
					Current
				</span>
			</div>
			<select
				value={selectedPresetId}
				onChange={(event) => setSelectedPresetId(event.target.value)}
				className="mt-3 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm"
				data-testid="photon-workspace-preset-select"
			>
				{presetOptions.map((preset) => (
					<option key={preset.id} value={preset.id}>
						{preset.label}
					</option>
				))}
			</select>
			<button
				type="button"
				className="mt-3 w-full rounded-2xl bg-slate-950 px-3 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
				onClick={() => void onCommitPreset(selectedPresetId)}
				disabled={!canCommit}
				data-testid="photon-workspace-preset-commit"
			>
				Commit preset
			</button>
		</div>
	);
};
