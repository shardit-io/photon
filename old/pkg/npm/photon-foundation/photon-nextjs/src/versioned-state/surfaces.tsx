"use client";

import type {
	PhotonVersionedStateDiffInput,
	PhotonVersionedStateDiffRenderer,
	PhotonVersionedStateLens,
} from "@init/photon";
import {
	AlertTriangle,
	Clock,
	GitCompare,
	History,
	LoaderCircle,
	PackagePlus,
	RefreshCw,
	RotateCcw,
	Save,
	Send,
	Trash2,
} from "lucide-react";
import { useMemo, useState } from "react";
import { createPhotonStructuredDiff } from "./diff";
import type {
	PhotonVersionedStateConflictState,
	PhotonVersionedStateHistoryEntry,
	PhotonVersionedStateOperationSummary,
	PhotonVersionedStateReleaseContent,
	PhotonVersionedStateReleaseSummary,
	PhotonVersionedStateStaleDraftState,
} from "./types";
import { isPhotonVersionedStateReadonlyLens } from "./url-state";

const formatDate = (value?: string | null) =>
	value ? new Date(value).toLocaleString() : "";

export const PhotonDocumentBar = ({
	title,
	lens,
	hasLocalDraft,
	hasServerDraft,
	canSave,
	canPublish,
	canDiscard,
	canAddToRelease,
	addedToRelease,
	onBack,
	onHistory,
	onSave,
	onPublish,
	onDiscard,
	onAddToRelease,
}: {
	title: string;
	lens: PhotonVersionedStateLens;
	hasLocalDraft?: boolean;
	hasServerDraft?: boolean;
	canSave?: boolean;
	canPublish?: boolean;
	canDiscard?: boolean;
	canAddToRelease?: boolean;
	/** This document is already staged in the active release — the action is a no-op. */
	addedToRelease?: boolean;
	onBack?: () => void;
	onHistory?: () => void;
	onSave?: () => void;
	onPublish?: () => void;
	onDiscard?: () => void;
	onAddToRelease?: () => void;
}) => (
	<div
		className="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white/90 p-3 text-slate-900 shadow-sm"
		data-testid="photon-versioned-document-bar"
	>
		{onBack ? (
			<button
				type="button"
				className="rounded-xl border px-3 py-2 text-sm"
				onClick={onBack}
			>
				Back
			</button>
		) : null}
		<div className="min-w-0 flex-1">
			<p className="truncate text-sm font-semibold">{title}</p>
			<p className="text-xs text-slate-500">
				Lens: {lens}
				{isPhotonVersionedStateReadonlyLens(lens) ? " · Read-only" : ""}
				{hasLocalDraft ? " · Local draft" : ""}
				{hasServerDraft ? " · Server draft" : ""}
			</p>
		</div>
		<button
			type="button"
			className="rounded-xl border px-3 py-2 text-sm"
			onClick={onHistory}
		>
			<History className="mr-2 inline h-4 w-4" />
			History
		</button>
		<button
			type="button"
			className="rounded-xl border px-3 py-2 text-sm disabled:opacity-50"
			disabled={!canSave || !onSave || isPhotonVersionedStateReadonlyLens(lens)}
			onClick={onSave}
		>
			<Save className="mr-2 inline h-4 w-4" />
			Save
		</button>
		{canDiscard && onDiscard ? (
			<button
				type="button"
				className="rounded-xl border px-3 py-2 text-sm disabled:opacity-50"
				disabled={isPhotonVersionedStateReadonlyLens(lens)}
				onClick={onDiscard}
			>
				<Trash2 className="mr-2 inline h-4 w-4" />
				Discard draft
			</button>
		) : null}
		{canAddToRelease && onAddToRelease ? (
			<button
				type="button"
				className="rounded-xl border px-3 py-2 text-sm disabled:opacity-50"
				disabled={isPhotonVersionedStateReadonlyLens(lens) || addedToRelease}
				onClick={onAddToRelease}
			>
				<PackagePlus className="mr-2 inline h-4 w-4" />
				{addedToRelease ? "In release" : "Add to release"}
			</button>
		) : null}
		{canPublish && onPublish ? (
			<button
				type="button"
				className="rounded-xl bg-slate-950 px-3 py-2 text-sm text-white"
				onClick={onPublish}
			>
				<Send className="mr-2 inline h-4 w-4" />
				Publish
			</button>
		) : null}
	</div>
);

export const PhotonHistoryPanel = ({
	entries,
	isLoading,
	canLoadMore,
	onLoadMore,
	onPreview,
	onRestore,
}: {
	entries: PhotonVersionedStateHistoryEntry[];
	isLoading?: boolean;
	canLoadMore?: boolean;
	onLoadMore?: () => void;
	onPreview?: (entry: PhotonVersionedStateHistoryEntry) => void;
	onRestore?: (entry: PhotonVersionedStateHistoryEntry) => void;
}) => (
	<section className="space-y-3" data-testid="photon-versioned-history-panel">
		<div className="flex items-center justify-between">
			<h2 className="text-sm font-semibold">Document history</h2>
			{isLoading ? <LoaderCircle className="h-4 w-4 animate-spin" /> : null}
		</div>
		<div className="space-y-2">
			{entries.map((entry) => (
				<div
					key={entry.id}
					className="rounded-2xl border border-slate-200 bg-white p-3"
				>
					<div className="flex items-start justify-between gap-3">
						<div>
							<p className="text-sm font-semibold">
								{entry.label ?? entry.eventType}
							</p>
							<p className="text-xs text-slate-500">
								{entry.actorLabel ?? "System"}{" "}
								{entry.recordedAt ? `· ${formatDate(entry.recordedAt)}` : ""}
								{entry.isLegacyImported ? " · Imported" : ""}
							</p>
						</div>
						<div className="flex gap-2">
							<button
								type="button"
								className="rounded-xl border px-2 py-1 text-xs"
								onClick={() => onPreview?.(entry)}
							>
								Preview
							</button>
							{onRestore ? (
								<button
									type="button"
									className="rounded-xl border px-2 py-1 text-xs"
									onClick={() => onRestore(entry)}
								>
									Restore
								</button>
							) : null}
						</div>
					</div>
				</div>
			))}
		</div>
		{canLoadMore ? (
			<button
				type="button"
				className="w-full rounded-xl border px-3 py-2 text-sm"
				onClick={onLoadMore}
			>
				Load older history
			</button>
		) : null}
	</section>
);

export const PhotonCompareView = ({
	base,
	compare,
	aggregateType = "unknown",
	aggregateId = "unknown",
	mode = "custom",
	renderer,
}: {
	base: unknown;
	compare: unknown;
	aggregateType?: string;
	aggregateId?: string;
	mode?: PhotonVersionedStateDiffInput["mode"];
	renderer?: PhotonVersionedStateDiffRenderer;
}) => {
	const diff = useMemo(
		() => createPhotonStructuredDiff(base, compare),
		[base, compare],
	);
	const input = useMemo(
		(): PhotonVersionedStateDiffInput => ({
			aggregateType,
			aggregateId,
			base,
			compare,
			mode,
		}),
		[aggregateId, aggregateType, base, compare, mode],
	);
	const DiffRenderer = renderer;

	return (
		<section className="space-y-2" data-testid="photon-versioned-compare-view">
			<h2 className="flex items-center gap-2 text-sm font-semibold">
				<GitCompare className="h-4 w-4" />
				Compare
			</h2>
			{DiffRenderer ? (
				<div data-testid="photon-versioned-module-diff">
					<DiffRenderer input={input} />
				</div>
			) : diff.length === 0 ? (
				<p className="rounded-xl bg-slate-50 p-3 text-sm text-slate-500">
					No visible changes.
				</p>
			) : (
				diff.map((entry) => (
					<div
						key={`${entry.path}:${entry.kind}`}
						className="rounded-xl border border-slate-200 p-3 text-xs"
					>
						<p className="font-semibold">{entry.path}</p>
						<p className="text-slate-500">{entry.kind}</p>
					</div>
				))
			)}
		</section>
	);
};

export const PhotonConflictDialog = ({
	conflict,
	open,
	aggregateType = "unknown",
	aggregateId = "unknown",
	renderer,
	onDiscard,
	onResolve,
}: {
	conflict: PhotonVersionedStateConflictState | null;
	open: boolean;
	aggregateType?: string;
	aggregateId?: string;
	renderer?: PhotonVersionedStateDiffRenderer;
	onDiscard?: () => void;
	onResolve?: () => void;
}) => {
	if (!open || !conflict) {
		return null;
	}

	return (
		<div
			className="fixed inset-0 z-[100] grid place-items-center bg-slate-950/40 p-4"
			data-testid="photon-versioned-conflict-dialog"
		>
			<div className="w-full max-w-3xl rounded-2xl bg-white p-5 text-slate-900 shadow-xl">
				<h2 className="flex items-center gap-2 text-base font-semibold">
					<AlertTriangle className="h-5 w-5 text-amber-600" />
					Review concurrent changes
				</h2>
				<p className="mt-2 text-sm text-slate-600">{conflict.message}</p>
				<div className="mt-4">
					<PhotonCompareView
						base={conflict.mine ?? conflict.base}
						compare={conflict.theirs}
						aggregateType={conflict.aggregateType ?? aggregateType}
						aggregateId={conflict.aggregateId ?? aggregateId}
						mode="conflict"
						renderer={renderer}
					/>
				</div>
				<div className="mt-4 flex justify-end gap-2">
					<button
						type="button"
						className="rounded-xl border px-3 py-2 text-sm"
						onClick={onDiscard}
					>
						Keep local draft
					</button>
					<button
						type="button"
						className="rounded-xl bg-slate-950 px-3 py-2 text-sm text-white"
						onClick={onResolve}
					>
						Resolve manually
					</button>
				</div>
			</div>
		</div>
	);
};

export const PhotonStaleDraftBanner = ({
	state,
	onViewChanges,
	onRebase,
	onDiscard,
}: {
	state: PhotonVersionedStateStaleDraftState | null;
	onViewChanges?: () => void;
	onRebase?: () => void;
	onDiscard?: () => void;
}) => {
	if (!state || state.mode === "ignored") {
		return null;
	}

	return (
		<div
			className="flex flex-wrap items-center gap-2 rounded-2xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950"
			data-testid="photon-versioned-stale-draft-banner"
		>
			<AlertTriangle className="h-4 w-4" />
			<span className="min-w-0 flex-1">
				This server draft is behind the published state.
			</span>
			{onViewChanges ? (
				<button
					type="button"
					className="rounded-xl border border-amber-300 px-3 py-1.5"
					onClick={onViewChanges}
				>
					View changes
				</button>
			) : null}
			{state.mode === "auto_rebase" && onRebase ? (
				<button
					type="button"
					className="rounded-xl border border-amber-300 px-3 py-1.5"
					onClick={onRebase}
				>
					<RefreshCw className="mr-2 inline h-4 w-4" />
					Rebase
				</button>
			) : null}
			{onDiscard ? (
				<button
					type="button"
					className="rounded-xl border border-amber-300 px-3 py-1.5"
					onClick={onDiscard}
				>
					Discard draft
				</button>
			) : null}
		</div>
	);
};

export const PhotonReleaseBar = ({
	activeRelease,
	onOpenPanel,
	onPreview,
	onPublish,
}: {
	activeRelease?: PhotonVersionedStateReleaseSummary | null;
	onOpenPanel?: () => void;
	onPreview?: () => void;
	onPublish?: () => void;
}) => (
	<div
		className="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white p-3 text-sm"
		data-testid="photon-versioned-release-bar"
	>
		<span className="min-w-0 flex-1 font-semibold">
			{activeRelease ? activeRelease.name : "No active release"}
		</span>
		<button
			type="button"
			className="rounded-xl border px-3 py-2"
			onClick={onOpenPanel}
		>
			Releases
		</button>
		{activeRelease ? (
			<>
				<button
					type="button"
					className="rounded-xl border px-3 py-2"
					onClick={onPreview}
				>
					Preview
				</button>
				<button
					type="button"
					className="rounded-xl bg-slate-950 px-3 py-2 text-white"
					onClick={onPublish}
				>
					Publish
				</button>
			</>
		) : null}
	</div>
);

const RELEASE_TYPE_LABELS: Record<string, string> = {
	document: "Pages",
	publication: "Posts",
	profile: "Profiles",
};

const releaseTypeLabel = (aggregateType: string): string =>
	RELEASE_TYPE_LABELS[aggregateType] ?? aggregateType;

const releaseSummaryString = (
	summary: Record<string, unknown> | undefined,
	keys: string[],
): string | null => {
	for (const key of keys) {
		const value = summary?.[key];

		if (typeof value === "string" && value.trim() !== "") {
			return value;
		}
	}

	return null;
};

const releaseContentTitle = (
	content: PhotonVersionedStateReleaseContent,
): string =>
	releaseSummaryString(content.summary, [
		"name",
		"title",
		"branch_name",
		"profile_name",
	]) ?? content.aggregateId;

const releaseContentMeta = (
	content: PhotonVersionedStateReleaseContent,
): string => {
	const route = releaseSummaryString(content.summary, ["route", "slug"]);
	const status = releaseSummaryString(content.summary, [
		"status",
		"branch_state",
	]);

	return [route, status].filter(Boolean).join(" · ") || content.aggregateId;
};

const groupReleaseContentsByType = (
	contents: PhotonVersionedStateReleaseContent[],
): [string, PhotonVersionedStateReleaseContent[]][] => {
	const groups = new Map<string, PhotonVersionedStateReleaseContent[]>();

	for (const content of contents) {
		const list = groups.get(content.aggregateType) ?? [];
		list.push(content);
		groups.set(content.aggregateType, list);
	}

	return [...groups.entries()];
};

export const PhotonReleasePanel = ({
	releases,
	contents,
	selectedReleaseId,
	onSelectRelease,
	onCreateRelease,
	onPublishRelease,
	onCancelRelease,
	onScheduleRelease,
	onPreviewContent,
	onRemoveContent,
	busy,
}: {
	releases: PhotonVersionedStateReleaseSummary[];
	contents?: PhotonVersionedStateReleaseContent[];
	selectedReleaseId?: string | null;
	onSelectRelease?: (release: PhotonVersionedStateReleaseSummary) => void;
	onCreateRelease?: (name: string) => void;
	onPublishRelease?: (release: PhotonVersionedStateReleaseSummary) => void;
	onCancelRelease?: (release: PhotonVersionedStateReleaseSummary) => void;
	onScheduleRelease?: (
		release: PhotonVersionedStateReleaseSummary,
		scheduledFor: string,
	) => void;
	/** Preview a staged content row (its release-scoped payload vs live). */
	onPreviewContent?: (content: PhotonVersionedStateReleaseContent) => void;
	/** Detach a staged content row from the release (omitted when read-only). */
	onRemoveContent?: (content: PhotonVersionedStateReleaseContent) => void;
	/** When true a lifecycle action is in flight; disables create/publish/cancel. */
	busy?: boolean;
}) => {
	const [draftName, setDraftName] = useState("");
	// Per-release datetime-local input for scheduling (keyed by release id).
	const [scheduleInputs, setScheduleInputs] = useState<Record<string, string>>(
		{},
	);
	// Lower bound for the schedule picker — the current LOCAL time as a
	// datetime-local string (YYYY-MM-DDTHH:mm), so clearly-past instants are
	// discouraged in the UI.
	const minScheduleValue = useMemo(() => {
		const now = new Date();
		return new Date(now.getTime() - now.getTimezoneOffset() * 60000)
			.toISOString()
			.slice(0, 16);
	}, []);
	// A draft or scheduled release is still open to publish/cancel; a
	// published/cancelled one is terminal.
	const isOpen = (release: PhotonVersionedStateReleaseSummary) =>
		release.status === "draft" || release.status === "scheduled";

	return (
		<section className="space-y-3" data-testid="photon-versioned-release-panel">
			<h2 className="text-sm font-semibold">Releases</h2>
			{onCreateRelease ? (
				<div className="flex gap-2">
					<input
						className="min-w-0 flex-1 rounded-xl border px-3 py-2 text-sm"
						placeholder="New release name"
						value={draftName}
						onChange={(event) => setDraftName(event.target.value)}
					/>
					<button
						type="button"
						className="rounded-xl border px-3 py-2 text-sm disabled:opacity-50"
						disabled={busy || draftName.trim() === ""}
						onClick={() => {
							onCreateRelease(draftName.trim());
							setDraftName("");
						}}
					>
						Create
					</button>
				</div>
			) : null}
			<div className="grid gap-2">
				{releases.map((release) => {
					const isSelected = selectedReleaseId === release.id;
					return (
						<div
							key={release.id}
							className={`rounded-2xl border p-3 ${isSelected ? "border-slate-900 bg-slate-50" : "border-slate-200"}`}
						>
							<button
								type="button"
								aria-pressed={isSelected}
								className="block w-full text-left"
								onClick={() => onSelectRelease?.(release)}
							>
								<span className="block text-sm font-semibold">
									{release.name}
								</span>
								<span className="text-xs text-slate-500">
									{release.status}
									{isSelected ? " · Active for Add to release" : ""}
								</span>
							</button>
							{isOpen(release) && (onPublishRelease || onCancelRelease) ? (
								<div className="mt-2 flex gap-2">
									{onPublishRelease ? (
										<button
											type="button"
											className="rounded-xl bg-slate-950 px-3 py-1.5 text-xs text-white disabled:opacity-50"
											disabled={busy}
											onClick={() => onPublishRelease(release)}
										>
											Publish
										</button>
									) : null}
									{onCancelRelease ? (
										<button
											type="button"
											className="rounded-xl border px-3 py-1.5 text-xs disabled:opacity-50"
											disabled={busy}
											onClick={() => onCancelRelease(release)}
										>
											Cancel
										</button>
									) : null}
									{onScheduleRelease && release.status === "draft" ? (
										<>
											<input
												type="datetime-local"
												className="min-w-0 rounded-xl border px-2 py-1 text-xs"
												min={minScheduleValue}
												value={scheduleInputs[release.id] ?? ""}
												onChange={(event) =>
													setScheduleInputs((current) => ({
														...current,
														[release.id]: event.target.value,
													}))
												}
											/>
											<button
												type="button"
												className="rounded-xl border px-3 py-1.5 text-xs disabled:opacity-50"
												disabled={busy || !scheduleInputs[release.id]}
												onClick={() => {
													const value = scheduleInputs[release.id];
													const date = value ? new Date(value) : null;
													// Guard the toISOString throw site (a native
													// datetime-local can't emit a malformed value, but
													// never trust the input shape blindly).
													if (date && !Number.isNaN(date.getTime())) {
														onScheduleRelease(release, date.toISOString());
													}
												}}
											>
												Schedule
											</button>
										</>
									) : null}
								</div>
							) : null}
						</div>
					);
				})}
			</div>
			{contents ? (
				contents.length === 0 ? (
					<p className="rounded-xl bg-slate-50 p-3 text-xs text-slate-500">
						No documents staged in this release yet.
					</p>
				) : (
					<div
						className="space-y-3"
						data-testid="photon-versioned-release-contents"
					>
						{groupReleaseContentsByType(contents).map(
							([aggregateType, rows]) => (
								<div key={aggregateType} className="space-y-1">
									<p className="text-xs font-semibold text-slate-600">
										{releaseTypeLabel(aggregateType)} · {rows.length}
									</p>
									{rows.map((content) => (
										<div
											key={`${content.releaseId}:${content.aggregateType}:${content.aggregateId}`}
											className="rounded-xl bg-slate-50 p-3 text-xs"
										>
											<div className="flex items-start justify-between gap-2">
												<div className="min-w-0">
													<span className="block font-medium text-slate-900">
														{releaseContentTitle(content)}
													</span>
													<span className="text-slate-500">
														{releaseContentMeta(content)}
													</span>
												</div>
												<div className="flex shrink-0 items-center gap-1">
													{onPreviewContent ? (
														<button
															type="button"
															className="rounded-lg border px-2 py-1 text-[11px]"
															onClick={() => onPreviewContent(content)}
														>
															Preview
														</button>
													) : null}
													{onRemoveContent ? (
														<button
															type="button"
															disabled={busy}
															className="rounded-lg border px-2 py-1 text-[11px] text-rose-600 disabled:opacity-50"
															onClick={() => onRemoveContent(content)}
														>
															Remove
														</button>
													) : null}
												</div>
											</div>
										</div>
									))}
								</div>
							),
						)}
					</div>
				)
			) : null}
		</section>
	);
};

export const PhotonTimeTravelBar = ({
	timestamp,
	onTimestampChange,
	onPreview,
}: {
	timestamp: string;
	onTimestampChange: (value: string) => void;
	onPreview?: () => void;
}) => (
	<div
		className="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white p-3 text-sm"
		data-testid="photon-versioned-time-travel-bar"
	>
		<Clock className="h-4 w-4" />
		<input
			className="min-w-0 flex-1 rounded-xl border px-3 py-2"
			value={timestamp}
			onChange={(event) => onTimestampChange(event.target.value)}
		/>
		<button
			type="button"
			className="rounded-xl border px-3 py-2"
			onClick={onPreview}
		>
			Preview time
		</button>
	</div>
);

export const PhotonOperationsPanel = ({
	operations,
}: {
	operations: PhotonVersionedStateOperationSummary[];
}) => {
	const [showCompleted, setShowCompleted] = useState(false);
	const visible = showCompleted
		? operations
		: operations.filter((operation) => operation.status !== "completed");

	return (
		<section
			className="space-y-3"
			data-testid="photon-versioned-operations-panel"
		>
			<div className="flex items-center justify-between gap-3">
				<h2 className="text-sm font-semibold">Operations</h2>
				<label className="flex items-center gap-2 text-xs">
					<input
						type="checkbox"
						checked={showCompleted}
						onChange={(event) => setShowCompleted(event.target.checked)}
					/>
					Show completed
				</label>
			</div>
			{visible.map((operation) => (
				<div
					key={operation.id}
					className="rounded-2xl border border-slate-200 p-3 text-sm"
				>
					<p className="font-semibold">{operation.label ?? operation.kind}</p>
					<p className="text-xs text-slate-500">{operation.status}</p>
				</div>
			))}
			{visible.length === 0 ? (
				<p className="rounded-xl bg-slate-50 p-3 text-sm text-slate-500">
					No editor-visible operations.
				</p>
			) : null}
		</section>
	);
};

export const PhotonRestoreRevisionButton = ({
	onRestore,
}: {
	onRestore?: () => void;
}) =>
	onRestore ? (
		<button
			type="button"
			className="rounded-xl border px-3 py-2 text-sm"
			onClick={onRestore}
		>
			<RotateCcw className="mr-2 inline h-4 w-4" />
			Restore revision
		</button>
	) : null;
