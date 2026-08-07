"use client";

import {
	Check,
	GitBranch,
	GitCommitHorizontal,
	Lock,
	Unlock,
} from "lucide-react";
import { useEffect, useState } from "react";
import type {
	PhotonWorkspaceDashboard,
	PhotonWorkspaceSelection,
} from "../../api/photon-workspace.models";
import type { PhotonWorkspaceService } from "../../api/photon-workspace.service";
import type { PhotonWorkspaceCreateProfileInput } from "../../api/photon-workspace.types";
import type { PhotonSdkProfileSources } from "../../sdk-types";
import { WorkspaceCreateProfileForm } from "./workspace-create-profile-form";

const HISTORY_PAGE_SIZE = 20;

type WorkspaceProfileSectionsProps = {
	dashboard: PhotonWorkspaceDashboard;
	selection: null | PhotonWorkspaceSelection;
	readonlyLabel: string | null;
	workspaceService: PhotonWorkspaceService;
	profileSources?: PhotonSdkProfileSources;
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
};

export const WorkspaceProfileSections = ({
	dashboard,
	selection,
	readonlyLabel,
	workspaceService,
	profileSources,
	onSelectionChange,
	onActivateProfile,
	onToggleMainBranchLock,
	onCreateBranch,
	onCreateProfile,
}: WorkspaceProfileSectionsProps) => {
	const profile = dashboard.profile ?? null;
	const branch = dashboard.branch ?? null;
	const currentProfileId = profile?.id ?? null;
	const currentRevisionId =
		dashboard.workspace?.ref.revisionId ?? branch?.headRevisionId ?? null;
	const revisions = dashboard.history;
	const branches = dashboard.branches;
	const [branchName, setBranchName] = useState("");
	const [visibleHistoryCount, setVisibleHistoryCount] =
		useState(HISTORY_PAGE_SIZE);
	const canLoadMoreHistory = visibleHistoryCount < revisions.length;
	const visibleRevisions = revisions.slice(0, visibleHistoryCount);

	useEffect(() => {
		setVisibleHistoryCount(HISTORY_PAGE_SIZE);
	}, [profile?.id, selection?.branch]);

	return (
		<>
			<WorkspaceCreateProfileForm
				dashboard={dashboard}
				workspaceService={workspaceService}
				profileSources={profileSources}
				onCreateProfile={onCreateProfile}
			/>

			<div className="rounded-2xl border border-slate-200 p-3">
				<p className="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">
					Profiles
				</p>
				<div className="space-y-2">
					{dashboard.profiles
						.slice()
						.sort((left, right) => left.name.localeCompare(right.name))
						.map((candidate) => (
							<button
								type="button"
								key={candidate.id}
								className={`flex w-full items-center justify-between rounded-2xl border px-3 py-2 text-left ${
									candidate.id === currentProfileId
										? "border-slate-900 bg-slate-950 text-white"
										: "border-slate-200 bg-slate-50 text-slate-700"
								}`}
								onClick={() =>
									void onSelectionChange({
										profileId: candidate.id,
										branch: candidate.activeBranch,
										revisionId: null,
									})
								}
								data-testid={`photon-profile-card-${candidate.key}`}
							>
								<span>
									<span className="block text-sm font-semibold">
										{candidate.name}
									</span>
									<span className="block text-xs opacity-80">
										{candidate.status}
									</span>
								</span>
								{candidate.id === dashboard.activeWorkspace?.ref.profileId ? (
									<Check size={16} />
								) : null}
							</button>
						))}
				</div>
				{profile ? (
					<div className="mt-3 flex gap-2">
						<button
							type="button"
							className="flex-1 rounded-2xl bg-slate-950 px-3 py-2 text-sm font-semibold text-white"
							onClick={() => void onActivateProfile(profile.id)}
							data-testid="photon-activate-profile"
						>
							Make active
						</button>
						<button
							type="button"
							className="flex items-center gap-2 rounded-2xl border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700"
							onClick={() =>
								void onToggleMainBranchLock(
									profile.id,
									!profile.branchPolicies.mainLocked,
								)
							}
							data-testid="photon-toggle-main-lock"
						>
							{profile.branchPolicies.mainLocked ? (
								<Lock size={16} />
							) : (
								<Unlock size={16} />
							)}
							{profile.branchPolicies.mainLocked ? "Main locked" : "Main open"}
						</button>
					</div>
				) : null}
			</div>

			{profile && branch && selection ? (
				<div className="rounded-2xl border border-slate-200 p-3">
					<div className="mb-2 flex items-center justify-between">
						<p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">
							Branches
						</p>
						<span
							className="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-600"
							data-testid="photon-current-branch"
						>
							{branch.name}
						</span>
					</div>
					<div className="space-y-2">
						{branches.map((candidate) => (
							<button
								type="button"
								key={candidate.name}
								className={`flex w-full items-center justify-between rounded-2xl border px-3 py-2 text-left ${
									candidate.name === branch.name
										? "border-sky-500 bg-sky-50 text-sky-700"
										: "border-slate-200 bg-white text-slate-700"
								}`}
								onClick={() =>
									void onSelectionChange({
										profileId: profile.id,
										branch: candidate.name,
										revisionId: null,
									})
								}
								data-testid={`photon-branch-card-${candidate.name}`}
							>
								<span className="flex items-center gap-2">
									<GitBranch size={15} />
									{candidate.name}
								</span>
								<span className="text-xs opacity-70">
									{candidate.headRevisionId}
								</span>
							</button>
						))}
					</div>
					<div className="mt-3 flex gap-2">
						<input
							value={branchName}
							onChange={(event) => setBranchName(event.target.value)}
							placeholder="feature-branch"
							className="min-w-0 flex-1 rounded-2xl border border-slate-200 px-3 py-2 text-sm"
							data-testid="photon-create-branch-input"
						/>
						<button
							type="button"
							className="rounded-2xl bg-slate-950 px-3 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
							onClick={() => {
								void onCreateBranch({
									profileId: profile.id,
									name: branchName,
									fromRevisionId: currentRevisionId ?? undefined,
								});
								setBranchName("");
							}}
							disabled={dashboard.capabilities?.canBranch !== true}
							data-testid="photon-create-branch-submit"
						>
							New branch
						</button>
					</div>
					{readonlyLabel ? (
						<p className="mt-2 text-xs text-slate-500">
							Readonly workspaces can still branch from the selected revision.
						</p>
					) : null}
				</div>
			) : null}

			{profile && branch ? (
				<div className="rounded-2xl border border-slate-200 p-3">
					<p className="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">
						History
					</p>
					<div className="space-y-2" data-testid="photon-history-list">
						{visibleRevisions.map((revision) => (
							<button
								type="button"
								key={revision.id}
								className={`flex w-full items-start justify-between rounded-2xl border px-3 py-2 text-left ${
									revision.id === currentRevisionId
										? "border-slate-950 bg-slate-950 text-white"
										: "border-slate-200 bg-white text-slate-700"
								}`}
								onClick={() =>
									void onSelectionChange({
										profileId: profile.id,
										branch: revision.branch,
										revisionId: revision.id,
									})
								}
								data-testid={`photon-history-revision-${revision.id}`}
							>
								<span>
									<span className="flex items-center gap-2 text-sm font-semibold">
										<GitCommitHorizontal size={14} />
										{revision.message}
									</span>
									<span className="mt-1 block text-xs opacity-80">
										{revision.branch} · {revision.actor.label}
									</span>
								</span>
								<span className="text-xs opacity-70">Open</span>
							</button>
						))}
					</div>
					{canLoadMoreHistory ? (
						<button
							type="button"
							className="mt-3 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700"
							onClick={() =>
								setVisibleHistoryCount((current) =>
									Math.min(current + HISTORY_PAGE_SIZE, revisions.length),
								)
							}
							data-testid="photon-history-load-more"
						>
							Load older revisions
						</button>
					) : null}
					<button
						type="button"
						className="mt-3 w-full rounded-2xl border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700"
						onClick={() =>
							void onSelectionChange({
								profileId: profile.id,
								branch: branch.name,
								revisionId: null,
							})
						}
						data-testid="photon-history-open-head"
					>
						Return to branch head
					</button>
				</div>
			) : null}
		</>
	);
};
