"use client";

import { useEffect, useRef, useState } from "react";
import type {
	PhotonWorkspaceConflict,
	PhotonWorkspaceDashboard,
	PhotonWorkspaceManualResolution,
	PhotonWorkspaceMergePreview,
	PhotonWorkspaceSelection,
} from "../../api/photon-workspace.models";
import type {
	PhotonWorkspaceMergeHeadExpectation,
	PhotonWorkspaceMergeStrategy,
} from "../../api/photon-workspace.types";

type WorkspaceMergeSectionProps = {
	dashboard: PhotonWorkspaceDashboard;
	selection: null | PhotonWorkspaceSelection;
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

const toConflictTestId = (path: string) => path.replace(/[^a-zA-Z0-9]+/g, "-");

export const WorkspaceMergeSection = ({
	dashboard,
	selection,
	onPreviewMerge,
	onApplyMerge,
}: WorkspaceMergeSectionProps) => {
	const profile = dashboard.profile ?? null;
	const branch = dashboard.branch ?? null;
	const branches = dashboard.branches;
	const mainBranchName =
		branches.find((candidate) => candidate.isMain)?.name ??
		profile?.activeBranch ??
		"main";
	const [mergeSourceBranch, setMergeSourceBranch] = useState("");
	const [mergeTargetBranch, setMergeTargetBranch] = useState(
		selection?.branch ?? "main",
	);
	const [mergeStrategy, setMergeStrategy] =
		useState<PhotonWorkspaceMergeStrategy>("take_source_branch");
	const [previewConflicts, setPreviewConflicts] = useState<
		PhotonWorkspaceConflict[]
	>([]);
	const [previewHeadExpectation, setPreviewHeadExpectation] =
		useState<null | PhotonWorkspaceMergeHeadExpectation>(null);
	const [manualResolutions, setManualResolutions] = useState<
		Record<string, PhotonWorkspaceManualResolution>
	>({});
	const mergeSourceBranchRef = useRef("");
	const mergeTargetBranchRef = useRef(selection?.branch ?? "main");
	const mergeStrategyRef =
		useRef<PhotonWorkspaceMergeStrategy>("take_source_branch");
	const manualResolutionsRef = useRef<
		Record<string, PhotonWorkspaceManualResolution>
	>({});

	useEffect(() => {
		const nextBranch = selection?.branch ?? "main";
		setMergeTargetBranch(nextBranch);
		mergeTargetBranchRef.current = nextBranch;
	}, [selection?.branch]);

	useEffect(() => {
		if (!profile) {
			mergeSourceBranchRef.current = "";
			setMergeSourceBranch("");
			return;
		}

		const fallbackSourceBranch =
			branches.find((candidate) => candidate.name !== mergeTargetBranch)
				?.name ??
			branches[0]?.name ??
			"";

		setMergeSourceBranch((current) => {
			if (
				current &&
				current !== mergeTargetBranch &&
				branches.some((candidate) => candidate.name === current)
			) {
				mergeSourceBranchRef.current = current;
				return current;
			}

			mergeSourceBranchRef.current = fallbackSourceBranch;
			return fallbackSourceBranch;
		});
	}, [branches, mergeTargetBranch, profile]);

	useEffect(() => {
		setPreviewConflicts([]);
		setPreviewHeadExpectation(null);
		setManualResolutions({});
		manualResolutionsRef.current = {};
	}, [
		profile?.id,
		selection?.branch,
		selection?.revisionId,
		mergeSourceBranch,
		mergeTargetBranch,
		mergeStrategy,
	]);

	if (!profile || !branch || !selection) {
		return null;
	}

	const targetBranchSummary =
		branches.find((candidate) => candidate.name === mergeTargetBranch) ?? null;
	const mergeTargetLocked =
		targetBranchSummary?.isMain === true
			? profile.branchPolicies.mainLocked === true
			: targetBranchSummary?.isLocked === true;
	const canApplyMerge =
		selection.revisionId === null &&
		dashboard.capabilities?.canMerge === true &&
		!mergeTargetLocked &&
		previewHeadExpectation !== null &&
		mergeSourceBranch.trim() !== "" &&
		mergeTargetBranch.trim() !== "";

	return (
		<div className="rounded-2xl border border-slate-200 p-3">
			<p className="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">
				Merge
			</p>
			<div className="grid grid-cols-2 gap-2">
				<select
					value={mergeSourceBranch}
					onChange={(event) => {
						mergeSourceBranchRef.current = event.target.value;
						setMergeSourceBranch(event.target.value);
					}}
					className="rounded-2xl border border-slate-200 px-3 py-2 text-sm"
					data-testid="photon-merge-source-branch"
				>
					{branches
						.filter((candidate) => candidate.name !== mergeTargetBranch)
						.map((candidate) => (
							<option key={candidate.name} value={candidate.name}>
								{candidate.name}
							</option>
						))}
				</select>
				<select
					value={mergeTargetBranch}
					onChange={(event) => {
						mergeTargetBranchRef.current = event.target.value;
						setMergeTargetBranch(event.target.value);
					}}
					className="rounded-2xl border border-slate-200 px-3 py-2 text-sm"
					data-testid="photon-merge-target-branch"
				>
					{branches.map((candidate) => (
						<option key={candidate.name} value={candidate.name}>
							{candidate.name}
						</option>
					))}
				</select>
			</div>
			<select
				value={mergeStrategy}
				onChange={(event) => {
					const nextStrategy = event.target
						.value as PhotonWorkspaceMergeStrategy;
					mergeStrategyRef.current = nextStrategy;
					setMergeStrategy(nextStrategy);
				}}
				className="mt-2 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm"
				data-testid="photon-merge-strategy"
			>
				<option value="take_source_branch">Overwrite with source branch</option>
				<option value="take_newest_change">Overwrite with newest change</option>
				<option value="manual">Manual conflict resolution</option>
			</select>
			<div className="mt-3 flex gap-2">
				<button
					type="button"
					className="flex-1 rounded-2xl border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700"
					onClick={async () => {
						try {
							const preview = await onPreviewMerge(
								mergeSourceBranchRef.current,
								mergeTargetBranchRef.current,
								mergeStrategyRef.current,
								manualResolutionsRef.current,
							);
							setPreviewConflicts(preview.conflicts);
							setPreviewHeadExpectation({
								expectedSourceHeadRevisionId:
									preview.sourceHeadRevisionId ?? undefined,
								expectedTargetHeadRevisionId:
									preview.targetHeadRevisionId ?? undefined,
							} satisfies PhotonWorkspaceMergeHeadExpectation);
							const nextManualResolutions = Object.fromEntries(
								preview.conflicts.map((conflict) => [
									conflict.path,
									manualResolutionsRef.current[conflict.path] ?? {
										kind: "source",
									},
								]),
							) as Record<string, PhotonWorkspaceManualResolution>;
							manualResolutionsRef.current = nextManualResolutions;
							setManualResolutions(nextManualResolutions);
						} catch {
							setPreviewHeadExpectation(null);
							setPreviewConflicts([]);
						}
					}}
					disabled={dashboard.capabilities?.canMerge !== true}
					data-testid="photon-merge-preview"
				>
					Preview merge
				</button>
				<button
					type="button"
					className="flex-1 rounded-2xl bg-slate-950 px-3 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
					onClick={() =>
						void onApplyMerge(
							mergeSourceBranchRef.current,
							mergeTargetBranchRef.current,
							mergeStrategyRef.current,
							manualResolutionsRef.current,
							previewHeadExpectation ?? undefined,
						)
					}
					disabled={!canApplyMerge}
					data-testid="photon-merge-apply"
				>
					Apply merge
				</button>
			</div>
			{mergeTargetLocked ? (
				<p className="mt-2 text-xs text-amber-700">
					{mergeTargetBranch === mainBranchName
						? "Main is locked. Unlock the profile before merging into main."
						: "This target branch is locked. Unlock it before merging."}
				</p>
			) : null}
			<div className="mt-3 space-y-2" data-testid="photon-merge-conflicts">
				{previewConflicts.length === 0 ? (
					<p className="rounded-2xl bg-slate-50 px-3 py-2 text-sm text-slate-500">
						No conflicts in preview.
					</p>
				) : (
					previewConflicts.map((conflict) => {
						const manualResolution = manualResolutions[conflict.path];
						const manualResolutionValue =
							manualResolution?.kind === "manual"
								? manualResolution.value
								: conflict.targetValue;
						const testId = toConflictTestId(conflict.path);

						return (
							<div
								key={conflict.path}
								className="rounded-2xl border border-amber-200 bg-amber-50 p-3"
								data-testid={`photon-merge-conflict-${testId}`}
							>
								<p className="text-sm font-semibold text-amber-900">
									{conflict.path}
								</p>
								<p className="mt-1 text-xs text-amber-800/80">
									source {conflict.sourceRevisionId ?? "n/a"} vs target{" "}
									{conflict.targetRevisionId ?? "n/a"}
								</p>
								{mergeStrategy === "manual" ? (
									<div className="mt-2 space-y-2">
										<div className="flex flex-wrap gap-2">
											{(
												[
													["source", "Take source"],
													["target", "Keep target"],
													["delete", "Delete value"],
													["manual", "Manual value"],
												] as const
											).map(([kind, label]) => (
												<button
													type="button"
													key={kind}
													className={`rounded-xl border px-3 py-2 text-sm ${
														manualResolutions[conflict.path]?.kind === kind
															? "border-slate-950 bg-slate-950 text-white"
															: "border-slate-200 bg-white text-slate-700"
													}`}
													onClick={() =>
														setManualResolutions((current) => {
															const nextManualResolutions: Record<
																string,
																PhotonWorkspaceManualResolution
															> = {
																...current,
																[conflict.path]:
																	kind === "manual"
																		? {
																				kind: "manual",
																				value: conflict.targetValue,
																			}
																		: { kind },
															};
															manualResolutionsRef.current =
																nextManualResolutions;
															return nextManualResolutions;
														})
													}
													data-testid={`photon-manual-resolution-${kind === "manual" ? "custom" : kind}-${testId}`}
												>
													{label}
												</button>
											))}
										</div>
										{manualResolution?.kind === "manual" ? (
											<textarea
												className="min-h-24 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 font-mono text-xs text-slate-700"
												value={JSON.stringify(manualResolutionValue, null, 2)}
												onChange={(event) => {
													try {
														const value = JSON.parse(event.target.value);
														setManualResolutions((current) => {
															const nextManualResolutions: Record<
																string,
																PhotonWorkspaceManualResolution
															> = {
																...current,
																[conflict.path]: {
																	kind: "manual",
																	value,
																},
															};
															manualResolutionsRef.current =
																nextManualResolutions;
															return nextManualResolutions;
														});
													} catch {
														// Keep the last valid value while the JSON is incomplete.
													}
												}}
												data-testid={`photon-manual-resolution-editor-${testId}`}
											/>
										) : null}
									</div>
								) : null}
							</div>
						);
					})
				)}
			</div>
		</div>
	);
};
