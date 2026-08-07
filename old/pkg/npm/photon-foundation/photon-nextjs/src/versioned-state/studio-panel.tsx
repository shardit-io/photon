"use client";

import type {
	PhotonVersionedStateCommandDefinition,
	PhotonVersionedStateDefinition,
	PhotonVersionedStateModuleDefinition,
} from "@init/photon";
import { usePhotonStudioDraftBody } from "@init/photon";
import { useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import {
	usePhotonDocumentHistory,
	usePhotonVersionedStateReleases,
} from "./hooks";
import {
	executeConfiguredCommand,
	resolvePhotonVersionedStateActionGuard,
} from "./state-helpers";
import {
	PhotonCompareView,
	PhotonConflictDialog,
	PhotonDocumentBar,
	PhotonHistoryPanel,
	PhotonOperationsPanel,
	PhotonReleasePanel,
	PhotonStaleDraftBanner,
} from "./surfaces";
import type {
	PhotonVersionedStateAggregateRef,
	PhotonVersionedStateConflictState,
	PhotonVersionedStateHistoryEntry,
	PhotonVersionedStateOperationSummary,
	PhotonVersionedStatePreviewResult,
	PhotonVersionedStateReleaseContent,
	PhotonVersionedStateReleaseSummary,
	PhotonVersionedStateStaleDraftState,
	PhotonVersionedStateTransport,
} from "./types";

const isRuntimeModule = (
	definition: PhotonVersionedStateDefinition,
): definition is PhotonVersionedStateModuleDefinition =>
	"capabilities" in definition ||
	"commands" in definition ||
	"diff" in definition;

const findModule = (
	modules: readonly PhotonVersionedStateDefinition[],
	aggregateType: string,
): PhotonVersionedStateModuleDefinition | null =>
	(modules.find(
		(module) =>
			module.aggregateType === aggregateType && isRuntimeModule(module),
	) as PhotonVersionedStateModuleDefinition | undefined) ?? null;

const findCommand = (
	module: PhotonVersionedStateModuleDefinition | null,
	kind: PhotonVersionedStateCommandDefinition["kind"],
) =>
	Object.values(module?.commands ?? {}).find(
		(command) => command.kind === kind,
	) ?? null;

// The comparable LIVE payload for a release preview: the current aggregate's
// `current_payload` (a document's raw payload) so it diffs cleanly against the raw
// materialized release payload; falls back to the whole currentState otherwise.
const releaseCurrentPayload = (
	result: PhotonVersionedStatePreviewResult,
): unknown => {
	const current = result.currentState;

	if (current && typeof current === "object" && "current_payload" in current) {
		return (
			(current as { current_payload?: unknown }).current_payload ?? current
		);
	}

	return current;
};

// Surface the backend's concurrency/error message for a failed release lifecycle
// action (a 409 carries { conflict: { message } }) instead of a generic string.
const releaseActionErrorMessage = (
	error: unknown,
	fallback: string,
): string => {
	const data = (error as { response?: { data?: unknown } })?.response?.data;

	if (data && typeof data === "object") {
		const conflict = (data as { conflict?: { message?: unknown } }).conflict;

		if (conflict && typeof conflict.message === "string") {
			return conflict.message;
		}

		const message = (data as { message?: unknown }).message;

		if (typeof message === "string" && message.trim() !== "") {
			return message;
		}
	}

	return fallback;
};

export const PhotonVersionedStateStudioPanel = ({
	title,
	aggregate,
	transport,
	modules,
	readonly,
	expectedAggregateVersion,
	serverDraftPresent,
	scopeId,
	draftBodyEnabled,
	onRefresh,
}: {
	title: string;
	aggregate: PhotonVersionedStateAggregateRef;
	transport: PhotonVersionedStateTransport;
	modules: readonly PhotonVersionedStateDefinition[];
	readonly?: boolean;
	expectedAggregateVersion?: number | null;
	/**
	 * Whether a server draft CURRENTLY exists for this document (from the
	 * resolved metadataBaseline), distinct from the `serverDraft` capability
	 * (which only says the type *supports* server drafts). When known it drives
	 * the Document Bar badge so "Server draft" reflects reality rather than always
	 * showing; null/undefined falls back to the capability for aggregates that do
	 * not report a baseline.
	 */
	serverDraftPresent?: boolean | null;
	/**
	 * Branch scope for a profile-workspace page (from metadataBaseline.scopeId).
	 * When set, draft/discard/publish are routed to the per-branch projection (the
	 * payload carries the scopeId): publish promotes the branch draft to that
	 * branch's served surface (scope-correct via publishBranchDraft), enabled once
	 * the page is writable and a branch draft exists (serverDraftPresent). Only
	 * Restore stays branch-disabled (it has no per-branch projection). null =
	 * default workspace (the full lifecycle).
	 */
	scopeId?: string | null;
	/**
	 * Whether the studio may attach the live canvas BODY to a save-draft (from
	 * metadataBaseline.draftBody — only when es_draft_body is on). When false
	 * (default) the panel never sends a body snapshot, so the draft stays
	 * metadata-only and the backend never rejects an unexpected body.
	 */
	draftBodyEnabled?: boolean;
	onRefresh?: () => void;
}) => {
	// The studio's live canvas body producer (null when no studio/canvas is
	// mounted — the consumer then omits the body). A1/P4-profile body PRODUCER.
	const draftBody = usePhotonStudioDraftBody();
	const module = useMemo(
		() => findModule(modules, aggregate.aggregateType),
		[aggregate.aggregateType, modules],
	);
	const capabilities = module?.capabilities ?? {};
	const saveDraftCommand = findCommand(module, "save-draft");
	const publishCommand = findCommand(module, "publish");
	const restoreCommand = findCommand(module, "restore");
	const discardDraftCommand = findCommand(module, "discard-draft");
	const resolveConflictCommand = findCommand(module, "resolve-conflict");
	const addToReleaseCommand = findCommand(module, "add-to-release");
	const [selectedEntry, setSelectedEntry] =
		useState<PhotonVersionedStateHistoryEntry | null>(null);
	const [previewResult, setPreviewResult] =
		useState<PhotonVersionedStatePreviewResult | null>(null);
	const [operations, setOperations] = useState<
		PhotonVersionedStateOperationSummary[]
	>([]);
	const [staleDraft, setStaleDraft] =
		useState<PhotonVersionedStateStaleDraftState | null>(null);
	const [conflict, setConflict] =
		useState<PhotonVersionedStateConflictState | null>(null);
	const [staleCompare, setStaleCompare] = useState<{
		base: unknown;
		compare: unknown;
	} | null>(null);
	// The release the next "Add to release" targets. Chosen in the release panel;
	// null means no active release, so the action is disabled (staging needs a
	// releaseId — without one the backend would record a plain local draft).
	const [selectedReleaseId, setSelectedReleaseId] = useState<string | null>(
		null,
	);
	// In-flight lock for the release lifecycle actions (create/publish/cancel) so a
	// double-click can't fire duplicate POSTs before the list reloads.
	const [releaseBusy, setReleaseBusy] = useState(false);
	// Staged aggregates of the SELECTED release (its release_contents) + a bump
	// counter so add-to-release re-fetches them after staging.
	const [releaseContents, setReleaseContents] = useState<
		PhotonVersionedStateReleaseContent[]
	>([]);
	const [contentsRefresh, setContentsRefresh] = useState(0);
	// The release-scoped preview of a staged content row (its materialized payload
	// vs the live state), shown as a compare view.
	const [releasePreview, setReleasePreview] = useState<{
		content: PhotonVersionedStateReleaseContent;
		result: PhotonVersionedStatePreviewResult;
	} | null>(null);
	const history = usePhotonDocumentHistory({
		transport,
		request: {
			...aggregate,
			filter: "all",
			limit: 30,
		},
	});
	const releases = usePhotonVersionedStateReleases({
		transport,
		aggregate,
		enabled: capabilities.release === true,
	});
	// Whether THIS document is already staged in the selected release — drives the
	// Document Bar "Add to release" affordance so a re-add reads as a no-op rather
	// than an action.
	const currentPageInSelectedRelease = useMemo(
		() =>
			Boolean(selectedReleaseId) &&
			releaseContents.some(
				(content) =>
					content.aggregateType === aggregate.aggregateType &&
					content.aggregateId === aggregate.aggregateId,
			),
		[
			aggregate.aggregateId,
			aggregate.aggregateType,
			releaseContents,
			selectedReleaseId,
		],
	);

	useEffect(() => {
		let cancelled = false;

		if (capabilities.operations !== true) {
			return;
		}

		void transport
			.operations({
				aggregateType: aggregate.aggregateType,
				aggregateId: aggregate.aggregateId,
			})
			.then((items) => {
				if (!cancelled) {
					setOperations(items);
				}
			});

		return () => {
			cancelled = true;
		};
	}, [
		aggregate.aggregateId,
		aggregate.aggregateType,
		capabilities.operations,
		transport,
	]);

	useEffect(() => {
		let cancelled = false;

		if (capabilities.staleDraft !== true) {
			return;
		}

		void transport.staleDraft(aggregate).then((state) => {
			if (!cancelled) {
				setStaleDraft(state);
			}
		});

		return () => {
			cancelled = true;
		};
	}, [aggregate, capabilities.staleDraft, transport]);

	// Never carry an active-release selection across documents. The panel is
	// normally remounted per route, but resetting on aggregateId change makes the
	// invariant explicit rather than relying on the host remount key.
	// biome-ignore lint/correctness/useExhaustiveDependencies: reset is keyed on the document id only
	useEffect(() => {
		setSelectedReleaseId(null);
	}, [aggregate.aggregateId]);

	// Load the selected release's staged contents (its release_contents rows). No
	// selection clears the list; a failure falls back to empty rather than throwing.
	useEffect(() => {
		let cancelled = false;

		// Any contents reload (selection change / re-stage) invalidates an open
		// per-content preview.
		setReleasePreview(null);

		if (!selectedReleaseId) {
			setReleaseContents([]);
			return;
		}

		void transport
			.releaseContents(selectedReleaseId)
			.then((items) => {
				if (!cancelled) {
					setReleaseContents(items);
				}
			})
			.catch(() => {
				if (!cancelled) {
					setReleaseContents([]);
				}
			});

		return () => {
			cancelled = true;
		};
	}, [selectedReleaseId, transport, contentsRefresh]);

	const preview = async (entry: PhotonVersionedStateHistoryEntry) => {
		setSelectedEntry(entry);
		setPreviewResult(null);
		const result = await transport.preview({
			...aggregate,
			lens: "revision",
			revisionId: entry.id,
		});
		setPreviewResult(result);
	};

	const restore = async (entry: PhotonVersionedStateHistoryEntry) => {
		// Defense in depth: a branch-scoped page must never restore onto the LIVE
		// surface — restore promotes a past revision through the generic
		// versioned-state endpoint, which bypasses the per-branch projection and
		// would clobber the default workspace. The History panel also hides Restore
		// when scopeId is set; this guards the programmatic path too.
		if (scopeId) {
			toast.error("Restore is not available for branch pages yet");
			return;
		}

		const guard = resolvePhotonVersionedStateActionGuard({
			readonly,
			capability: capabilities.restore === true,
			command: restoreCommand,
			unsupportedMessage: "Restore is not available for this document",
			missingCommandMessage: "Restore is not available for this document",
		});

		if (!guard.allowed) {
			toast.error(
				guard.message ?? "Restore is not available for this document",
			);
			return;
		}

		setConflict(null);
		const result = await transport.restore({
			...aggregate,
			command: restoreCommand?.id ?? "",
			endpoint: restoreCommand?.endpoint,
			method: restoreCommand?.method,
			revisionId: entry.id,
			expectedAggregateVersion,
		});

		if (result.conflict) {
			setConflict(result.conflict);
			return;
		}

		toast.success("Revision restored");
		await history.reload();
		onRefresh?.();
	};

	const runConfiguredCommand = (
		command: PhotonVersionedStateCommandDefinition | null,
		successMessage: string,
		capability?: boolean,
		payload?: Record<string, unknown>,
	) =>
		executeConfiguredCommand({
			command,
			successMessage,
			capability,
			payload,
			transport,
			aggregate,
			readonly,
			expectedAggregateVersion,
			onConflict: setConflict,
			onSuccess: history.reload,
			onRefresh,
		});

	// Release lifecycle (create / publish / cancel) — global release operations,
	// not aggregate-scoped, so they use the dedicated transport methods. A single
	// in-flight lock (`releaseBusy`) disables the panel actions while a request is
	// pending so a double-click can't fire duplicate POSTs. Each action reloads the
	// release list afterwards; publish/cancel also drop a stale active selection so
	// a terminal release can't remain the Add-to-release target. On failure the
	// backend's conflict/error message is surfaced (a 409 throws here — these
	// methods do not route through the document conflict dialog, which is a
	// field-merge surface that does not apply to release ops).
	const runReleaseAction = async (
		action: () => Promise<void>,
		successMessage: string,
		failureMessage: string,
	) => {
		if (releaseBusy) {
			return;
		}

		setReleaseBusy(true);

		try {
			await action();
			toast.success(successMessage);
			await releases.reload();
		} catch (caught) {
			toast.error(releaseActionErrorMessage(caught, failureMessage));
		} finally {
			setReleaseBusy(false);
		}
	};

	const createRelease = (name: string) =>
		runReleaseAction(
			async () => {
				await transport.createRelease({ name });
			},
			`Release “${name}” created`,
			"Could not create the release",
		);

	const publishRelease = (release: PhotonVersionedStateReleaseSummary) =>
		runReleaseAction(
			async () => {
				await transport.publishRelease(release.id);
				if (selectedReleaseId === release.id) {
					setSelectedReleaseId(null);
				}
				onRefresh?.();
			},
			`Release “${release.name}” published`,
			"Could not publish the release",
		);

	const cancelRelease = (release: PhotonVersionedStateReleaseSummary) =>
		runReleaseAction(
			async () => {
				await transport.cancelRelease(release.id);
				if (selectedReleaseId === release.id) {
					setSelectedReleaseId(null);
				}
			},
			`Release “${release.name}” cancelled`,
			"Could not cancel the release",
		);

	// Scheduling leaves the release OPEN (still editable/selectable), so the active
	// selection is kept. `scheduledFor` is an ISO-8601 instant.
	const scheduleRelease = (
		release: PhotonVersionedStateReleaseSummary,
		scheduledFor: string,
	) =>
		runReleaseAction(
			async () => {
				await transport.scheduleRelease(release.id, { scheduledFor });
			},
			`Release “${release.name}” scheduled`,
			"Could not schedule the release",
		);

	// Preview a staged content row: its release-scoped materialized payload vs the
	// live state, shown as a structured compare view.
	const previewReleaseContent = async (
		content: PhotonVersionedStateReleaseContent,
	) => {
		if (!selectedReleaseId) {
			return;
		}

		try {
			const result = await transport.preview({
				aggregateType: content.aggregateType,
				aggregateId: content.aggregateId,
				lens: "release",
				releaseId: selectedReleaseId,
			});
			setReleasePreview({ content, result });
		} catch {
			toast.error("Could not load the release preview");
		}
	};

	// Detach a staged aggregate from the selected release. Reuses the release-op
	// busy-lock/toast wrapper; on success it refetches the contents list (and drops
	// an open preview that pointed at the removed item).
	const removeReleaseContent = (content: PhotonVersionedStateReleaseContent) =>
		runReleaseAction(
			async () => {
				if (!selectedReleaseId) {
					return;
				}
				await transport.removeFromRelease(
					selectedReleaseId,
					content.aggregateType,
					content.aggregateId,
				);
				setContentsRefresh((value) => value + 1);
				setReleasePreview((current) =>
					current &&
					current.content.aggregateId === content.aggregateId &&
					current.content.aggregateType === content.aggregateType
						? null
						: current,
				);
			},
			"Removed from release",
			"Could not remove from the release",
		);

	return (
		<div
			className="space-y-4"
			data-testid="photon-versioned-state-studio-panel"
		>
			<PhotonDocumentBar
				title={module?.label ?? title}
				lens={readonly ? "revision" : "current"}
				hasLocalDraft={capabilities.localDraft === true}
				hasServerDraft={
					capabilities.serverDraft === true &&
					(serverDraftPresent ?? capabilities.serverDraft === true)
				}
				canSave={!readonly && Boolean(saveDraftCommand)}
				canPublish={
					!readonly &&
					capabilities.publish === true &&
					Boolean(publishCommand) &&
					// For a profile-branch page, Publish promotes the per-branch draft to
					// that branch's published surface — only offer it when a branch draft
					// exists (metadataBaseline.hasServerDraft). Default workspace
					// (no scopeId) is unchanged.
					(!scopeId || serverDraftPresent === true)
				}
				canDiscard={
					!readonly &&
					capabilities.serverDraft === true &&
					Boolean(discardDraftCommand) &&
					// A profile-branch draft lives in the per-branch projection, not the
					// live draft surface — only offer Discard when one actually exists
					// (metadataBaseline.hasServerDraft), else a scoped discard hits the
					// handler's "no draft to discard" guard. The default workspace
					// (no scopeId) keeps its prior behavior.
					(!scopeId || serverDraftPresent === true)
				}
				canAddToRelease={
					!readonly &&
					capabilities.release === true &&
					Boolean(addToReleaseCommand) &&
					selectedReleaseId !== null
				}
				addedToRelease={currentPageInSelectedRelease}
				onHistory={history.reload}
				onSave={
					saveDraftCommand
						? async () => {
								// A1/P4-profile body PRODUCER — when the page supports a draft
								// body (metadataBaseline.draftBody, i.e. es_draft_body on) capture
								// the live canvas body and stage it WITH the draft; else stay
								// metadata-only (sending a body when disabled would 422).
								let bodySnapshot: Awaited<
									ReturnType<
										NonNullable<typeof draftBody>["getDraftBodySnapshot"]
									>
								>;
								if (draftBodyEnabled && draftBody) {
									try {
										bodySnapshot = await draftBody.getDraftBodySnapshot();
									} catch {
										// Capturing the body uploads a snapshot and THROWS on a
										// failed upload — surface it (mirrors runReleaseAction)
										// instead of letting the rejection escape onClick
										// silently, which would leave the admin believing the
										// draft saved.
										toast.error(
											"Could not capture the page body — the draft was not saved",
										);
										return;
									}
								}
								// Route to the per-branch draft projection for a profile page
								// (scopeId) and/or carry the captured body. Empty → undefined.
								const payload =
									scopeId || bodySnapshot
										? {
												...(scopeId ? { scopeId } : {}),
												...(bodySnapshot ? { bodySnapshot } : {}),
											}
										: undefined;
								await runConfiguredCommand(
									saveDraftCommand,
									"Draft saved",
									undefined,
									payload,
								);
							}
						: undefined
				}
				onPublish={
					publishCommand
						? () =>
								runConfiguredCommand(
									publishCommand,
									"Published",
									capabilities.publish === true,
									// Promote the per-branch draft for a profile page.
									scopeId ? { scopeId } : undefined,
								)
						: undefined
				}
				onDiscard={
					discardDraftCommand
						? () =>
								runConfiguredCommand(
									discardDraftCommand,
									"Draft discarded",
									capabilities.serverDraft === true,
									// Discard the per-branch draft for a profile page.
									scopeId ? { scopeId } : undefined,
								)
						: undefined
				}
				onAddToRelease={
					addToReleaseCommand && selectedReleaseId
						? async () => {
								await runConfiguredCommand(
									addToReleaseCommand,
									"Added to release",
									capabilities.release === true,
									{ releaseId: selectedReleaseId },
								);
								// The staged set changed — re-fetch the selected release's contents.
								setContentsRefresh((value) => value + 1);
							}
						: undefined
				}
			/>
			<PhotonStaleDraftBanner
				state={staleDraft}
				onViewChanges={
					staleDraft?.surface
						? () =>
								setStaleCompare({
									base: staleDraft.surface?.base,
									compare: staleDraft.surface?.draft,
								})
						: undefined
				}
				onRebase={
					resolveConflictCommand
						? () =>
								runConfiguredCommand(
									resolveConflictCommand,
									"Draft rebased",
									capabilities.staleDraft === true,
								)
						: undefined
				}
				onDiscard={
					discardDraftCommand
						? () =>
								runConfiguredCommand(
									discardDraftCommand,
									"Draft discarded",
									capabilities.serverDraft === true,
									// Discard the per-branch draft for a profile page.
									scopeId ? { scopeId } : undefined,
								)
						: undefined
				}
			/>
			<div className="grid gap-4 xl:grid-cols-[minmax(0,1.1fr)_minmax(280px,0.9fr)]">
				<PhotonHistoryPanel
					entries={history.entries}
					isLoading={history.isLoading}
					canLoadMore={history.canLoadMore}
					onLoadMore={history.loadMore}
					onPreview={preview}
					onRestore={
						// Restore promotes a past revision onto the LIVE surface — not
						// scope-correct for a profile-branch page (it bypasses the
						// per-branch projection). Hidden for scoped pages until a
						// branch-scoped restore slice lands.
						!readonly &&
						!scopeId &&
						capabilities.restore === true &&
						restoreCommand
							? restore
							: undefined
					}
				/>
				<div className="space-y-4">
					{staleCompare ? (
						<PhotonCompareView
							base={staleCompare.base}
							compare={staleCompare.compare}
							aggregateType={aggregate.aggregateType}
							aggregateId={aggregate.aggregateId}
							mode="conflict"
							renderer={module?.diff}
						/>
					) : null}
					{selectedEntry && previewResult ? (
						<PhotonCompareView
							base={previewResult?.baseState ?? previewResult?.state}
							compare={previewResult?.currentState ?? selectedEntry.payload}
							aggregateType={aggregate.aggregateType}
							aggregateId={aggregate.aggregateId}
							mode="revision-current"
							renderer={module?.diff}
						/>
					) : null}
					{releasePreview ? (
						releasePreview.result.releasePayload == null ? (
							// Some releasable types (e.g. profile) store their release
							// preview out-of-band, so the generic materialized payload is
							// absent — show an honest notice rather than a misleading
							// "everything removed" diff against null.
							<p className="rounded-xl bg-slate-50 p-3 text-xs text-slate-500">
								No staged payload preview is available for this content type.
							</p>
						) : (
							<PhotonCompareView
								base={releaseCurrentPayload(releasePreview.result)}
								compare={releasePreview.result.releasePayload}
								aggregateType={releasePreview.content.aggregateType}
								aggregateId={releasePreview.content.aggregateId}
								mode="release-current"
							/>
						)
					) : null}
					{capabilities.release === true ? (
						<PhotonReleasePanel
							releases={releases.releases}
							contents={selectedReleaseId ? releaseContents : undefined}
							selectedReleaseId={selectedReleaseId}
							onSelectRelease={(release) => setSelectedReleaseId(release.id)}
							onCreateRelease={!readonly ? createRelease : undefined}
							onPublishRelease={!readonly ? publishRelease : undefined}
							onCancelRelease={!readonly ? cancelRelease : undefined}
							onScheduleRelease={!readonly ? scheduleRelease : undefined}
							onPreviewContent={previewReleaseContent}
							onRemoveContent={!readonly ? removeReleaseContent : undefined}
							busy={releaseBusy}
						/>
					) : null}
					{capabilities.operations === true ? (
						<PhotonOperationsPanel operations={operations} />
					) : null}
				</div>
			</div>
			<PhotonConflictDialog
				conflict={conflict}
				open={Boolean(conflict)}
				aggregateType={aggregate.aggregateType}
				aggregateId={aggregate.aggregateId}
				renderer={module?.diff}
				onDiscard={() => setConflict(null)}
				onResolve={
					resolveConflictCommand
						? () =>
								runConfiguredCommand(
									resolveConflictCommand,
									"Conflict resolved",
									capabilities.conflict === true,
								)
						: () => setConflict(null)
				}
			/>
		</div>
	);
};
