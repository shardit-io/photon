"use client";

import type { Doc as YDoc } from "yjs";
import {
	useCallback,
	useEffect,
	useMemo,
	useReducer,
	useRef,
	useState,
} from "react";
import { toast } from "sonner";
import { clonePhotonValue } from "../../helpers/path";
import {
	photonInitialSaveState,
	photonSaveReducer,
	toExternalSaveState,
} from "./photon-save-reducer";
import type {
	PhotonDocument,
	PhotonPageSettings,
	PhotonResources,
	PhotonSite,
	PhotonWorkspaceCapabilities,
	PhotonWorkspaceDescriptor,
} from "../../types";
import type {
	PhotonDocumentBodySnapshot,
	PhotonStudioCollaborationConfig,
	PhotonStudioMetadataBaseline,
	PhotonStudioProps,
	PhotonStudioSavePayload,
	PhotonStudioSaveReason,
} from "../types";
import {
	canSavePhotonStudioDocument,
	createPhotonStudioSaveResult,
	createPhotonStudioSavePayload,
	getDefaultPhotonAutosaveEnabled,
	getPhotonStudioFingerprint,
	type ParsedPersistedDraft,
	normalizePhotonStudioCapabilities,
	normalizePhotonStudioWorkspace,
	parseBooleanStorageValue,
	parsePersistedDraft,
	preparePhotonStudioSavePayload,
	resolvePhotonStudioRecoveredDraft,
	resolvePhotonStudioDraftStorageKey,
	resolvePhotonStudioWorkspaceKey,
} from "./persistence-helpers";
import {
	getStudioStorageItem,
	removeStudioStorageItem,
	setStudioStorageItem,
} from "./studio-browser-storage";

type UseStudioPersistenceProps = {
	initialDocument: PhotonDocument;
	initialResources: PhotonResources;
	initialPageSettings: PhotonPageSettings;
	initialSite: PhotonSite;
	contentRevision: number;
	persistedDocument: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	isAdmin: boolean;
	workspace?: PhotonWorkspaceDescriptor;
	capabilities?: Partial<PhotonWorkspaceCapabilities>;
	draftStorageKey: string;
	autosaveStorageKey: string;
	contentLocale: string;
	documentBodyUploadUrl?: string;
	documentBodyUploadHeaders?: HeadersInit;
	initialMetadataBaseline?: PhotonStudioMetadataBaseline;
	collaboration?: PhotonStudioCollaborationConfig;
	liveBodyDocument?: YDoc | null;
	isBodyDirty?: boolean;
	onSaveDocument?: PhotonStudioProps["onSaveDocument"];
	onCollaborationChange?: (
		collaboration?: PhotonStudioCollaborationConfig | null,
	) => void;
	onBodyPersisted?: () => void;
	replaceState: (
		document: PhotonDocument,
		resources?: PhotonResources,
		pageSettings?: PhotonPageSettings,
		site?: PhotonSite,
		options?: {
			workspace?: PhotonWorkspaceDescriptor;
			capabilities?: Partial<PhotonWorkspaceCapabilities>;
		},
	) => void;
	syncExternalState: (input: {
		initialDocument: PhotonDocument;
		initialResources?: PhotonResources;
		initialPageSettings?: PhotonPageSettings;
		initialSite?: PhotonSite;
		workspace?: PhotonWorkspaceDescriptor;
		capabilities?: Partial<PhotonWorkspaceCapabilities>;
	}) => void;
};

const readSaveResponseData = (error: unknown): null | {
	metadataBaseline?: PhotonStudioMetadataBaseline | null;
	collaboration?: PhotonStudioCollaborationConfig | null;
	currentDocument?: PhotonDocument;
} => {
	const responseData =
		typeof error === "object" && error !== null
			? (error as { response?: { data?: unknown } }).response?.data
			: null;

	if (typeof responseData !== "object" || responseData === null) {
		return null;
	}

	return responseData as {
		metadataBaseline?: PhotonStudioMetadataBaseline | null;
		collaboration?: PhotonStudioCollaborationConfig | null;
		currentDocument?: PhotonDocument;
	};
};

const resolvePhotonStudioSaveFailureDescription = (error: unknown): string => {
	const responseData =
		typeof error === "object" && error !== null
			? (error as { response?: { data?: unknown } }).response?.data
			: null;

	if (typeof responseData === "object" && responseData !== null) {
		const candidate = responseData as {
			code?: unknown;
			message?: unknown;
		};

		if (candidate.code === "photon_workspace_head_mismatch") {
			return "This workspace changed before the save finished. Refresh the workspace, then apply the local draft again.";
		}

		if (typeof candidate.message === "string" && candidate.message.trim()) {
			return candidate.message;
		}
	}

	return error instanceof Error ? error.message : "Failed to save the document.";
};

export const useStudioPersistence = ({
	initialDocument,
	initialResources,
	initialPageSettings,
	initialSite,
	contentRevision,
	persistedDocument,
	resources,
	pageSettings,
	site,
	isAdmin,
	workspace,
	capabilities,
	draftStorageKey,
	autosaveStorageKey,
	contentLocale,
	documentBodyUploadUrl,
	documentBodyUploadHeaders,
	initialMetadataBaseline,
	collaboration,
	liveBodyDocument,
	isBodyDirty = false,
	onSaveDocument,
	onCollaborationChange,
	onBodyPersisted,
	replaceState,
	syncExternalState,
}: UseStudioPersistenceProps) => {
	const normalizedWorkspace = useMemo(
		() => normalizePhotonStudioWorkspace(workspace),
		[workspace],
	);
	const normalizedCapabilities = useMemo(
		() => normalizePhotonStudioCapabilities(capabilities),
		[capabilities],
	);
	const workspaceKey = useMemo(
		() => resolvePhotonStudioWorkspaceKey(normalizedWorkspace),
		[normalizedWorkspace],
	);
	const draftStorageScopeKey = useMemo(
		() =>
			resolvePhotonStudioDraftStorageKey({
				baseKey: draftStorageKey,
				workspace: normalizedWorkspace,
			}),
		[draftStorageKey, normalizedWorkspace],
	);
	const canSaveDocument = useMemo(
		() =>
			canSavePhotonStudioDocument({
				isAdmin,
				workspace: normalizedWorkspace,
				capabilities: normalizedCapabilities,
			}),
		[isAdmin, normalizedCapabilities, normalizedWorkspace],
	);
	const [autosaveEnabled, setAutosaveEnabled] = useState(
		getDefaultPhotonAutosaveEnabled,
	);
	const [recoveredDraft, setRecoveredDraft] =
		useState<ParsedPersistedDraft | null>(null);
	const [saveStateInternal, dispatchSaveState] = useReducer(
		photonSaveReducer,
		photonInitialSaveState,
	);
	const hasHydrated = saveStateInternal.kind !== "hydrating";
	const saveState = toExternalSaveState(saveStateInternal);
	const [lastSavedRevision, setLastSavedRevision] = useState(0);
	const [metadataBaseline, setMetadataBaseline] = useState<
		PhotonStudioMetadataBaseline | null
	>(initialMetadataBaseline ?? null);
	const [lastSavedState, setLastSavedState] =
		useState<PhotonStudioSavePayload>(() => ({
			...createPhotonStudioSavePayload({
				workspace: clonePhotonValue(normalizedWorkspace),
				expectedAggregateVersion:
					initialMetadataBaseline?.expectedAggregateVersion ?? null,
				expectedHeadRevisionId: normalizedWorkspace.headRevisionId ?? null,
				saveMode: "manual",
				document: clonePhotonValue(initialDocument),
				resources: clonePhotonValue(initialResources),
				pageSettings: clonePhotonValue(initialPageSettings),
				site: clonePhotonValue(initialSite),
			}),
		}));
	const hasLoadedDraftRef = useRef<string | null>(null);
	const contentRevisionRef = useRef(contentRevision);
	const lastSavedStateRef = useRef(lastSavedState);
	const initialStateFingerprint = useMemo(
		() =>
			getPhotonStudioFingerprint(
				initialDocument,
				initialResources,
				initialPageSettings,
				initialSite,
				normalizedWorkspace,
			),
		[
			initialDocument,
			initialPageSettings,
			initialResources,
			initialSite,
			normalizedWorkspace,
		],
	);
	const hasUnsavedChanges = contentRevision !== lastSavedRevision;

	useEffect(() => {
		contentRevisionRef.current = contentRevision;
	}, [contentRevision]);

	useEffect(() => {
		lastSavedStateRef.current = lastSavedState;
	}, [lastSavedState]);

	useEffect(() => {
		setMetadataBaseline(initialMetadataBaseline ?? null);
	}, [initialMetadataBaseline]);

	useEffect(() => {
		const nextLastSavedState = createPhotonStudioSavePayload({
			workspace: clonePhotonValue(normalizedWorkspace),
			expectedAggregateVersion:
				initialMetadataBaseline?.expectedAggregateVersion ?? null,
			expectedHeadRevisionId: normalizedWorkspace.headRevisionId ?? null,
			saveMode: "manual",
			document: clonePhotonValue(initialDocument),
			resources: clonePhotonValue(initialResources),
			pageSettings: clonePhotonValue(initialPageSettings),
			site: clonePhotonValue(initialSite),
		});

		setLastSavedRevision(0);
		lastSavedStateRef.current = nextLastSavedState;
		setLastSavedState(nextLastSavedState);
		setRecoveredDraft(null);
		dispatchSaveState({ type: "RESET" });
	}, [
		initialDocument,
		initialPageSettings,
		initialResources,
		initialSite,
		initialMetadataBaseline,
		draftStorageScopeKey,
	]);

	useEffect(() => {
		setLastSavedState((currentState) => ({
			...currentState,
			workspace: clonePhotonValue(normalizedWorkspace),
		}));
	}, [normalizedWorkspace]);

	useEffect(() => {
		if (
			!isAdmin ||
			hasLoadedDraftRef.current === workspaceKey ||
			typeof window === "undefined"
		) {
			return;
		}

		hasLoadedDraftRef.current = workspaceKey;
		let cancelled = false;

		void (async () => {
			try {
				const [storedAutosave, storedDraft] = await Promise.all([
					getStudioStorageItem<boolean>(autosaveStorageKey, {
						parseLegacy: parseBooleanStorageValue,
						serializeLegacy: String,
					}),
					getStudioStorageItem(draftStorageScopeKey, {
						parseLegacy: (rawValue) =>
							parsePersistedDraft(rawValue, initialDocument.updatedAt),
					}),
				]);

				if (cancelled) {
					return;
				}

				if (storedAutosave !== null) {
					setAutosaveEnabled(storedAutosave);
				}

				const recoveredDraft = resolvePhotonStudioRecoveredDraft({
					storedDraft,
					workspace: normalizedWorkspace,
					workspaceKey,
					initialStateFingerprint,
					canSaveDocument,
					contentRevision: contentRevisionRef.current,
				});

				if (!recoveredDraft) {
					return;
				}

				setRecoveredDraft(recoveredDraft);
			} finally {
				if (!cancelled) {
					dispatchSaveState({ type: "HYDRATE_DONE" });
				}
			}
		})();

		return () => {
			cancelled = true;
		};
	}, [
		autosaveStorageKey,
		canSaveDocument,
		draftStorageScopeKey,
		initialDocument,
		initialStateFingerprint,
		isAdmin,
		normalizedCapabilities,
		normalizedWorkspace,
		replaceState,
		workspaceKey,
	]);

	useEffect(() => {
		if (recoveredDraft !== null && hasUnsavedChanges) {
			setRecoveredDraft(null);
		}
	}, [hasUnsavedChanges, recoveredDraft]);

	useEffect(() => {
		if (
			typeof window === "undefined" ||
			!isAdmin ||
			!hasHydrated ||
			!canSaveDocument
		) {
			return;
		}

		if (hasUnsavedChanges) {
			const timeoutId = window.setTimeout(() => {
				void setStudioStorageItem(draftStorageScopeKey, {
					workspaceKey,
					document: clonePhotonValue(persistedDocument),
					resources: clonePhotonValue(resources),
					pageSettings: clonePhotonValue(pageSettings),
					site: clonePhotonValue(site),
				});
			}, 180);

			return () => window.clearTimeout(timeoutId);
		}

		if (recoveredDraft !== null) {
			return;
		}

		void removeStudioStorageItem(draftStorageScopeKey);
	}, [
		canSaveDocument,
		draftStorageScopeKey,
		hasHydrated,
		hasUnsavedChanges,
		isAdmin,
		pageSettings,
		persistedDocument,
		recoveredDraft,
		resources,
		site,
		workspaceKey,
	]);

	useEffect(() => {
		if (typeof window === "undefined" || !isAdmin || !hasHydrated) {
			return;
		}

		void setStudioStorageItem(autosaveStorageKey, autosaveEnabled, {
			serializeLegacy: String,
		});
	}, [autosaveEnabled, autosaveStorageKey, hasHydrated, isAdmin]);

	const saveDocument = useCallback(
		async (reason: PhotonStudioSaveReason) => {
			const isAlreadySaving = saveStateInternal.kind === "saving";
			if (!canSaveDocument || isAlreadySaving) {
				if (reason !== "autosave" && isAdmin) {
					toast.error("Save unavailable", {
						description: isAlreadySaving
							? "A save is already in progress."
							: "This workspace is readonly or direct commits are currently blocked.",
					});
				}

				return;
			}

			dispatchSaveState({ type: "START_SAVE" });

			try {
				const baseSavedState = lastSavedStateRef.current;
				const persistedState =
					(await onSaveDocument?.(
						await preparePhotonStudioSavePayload({
							workspace: normalizedWorkspace,
							metadataBaseline,
							collaboration,
							expectedHeadRevisionId:
								baseSavedState.expectedHeadRevisionId ??
								normalizedWorkspace.headRevisionId ??
								null,
							persistBody: collaboration
								? isBodyDirty
									? "always"
									: "skip"
								: "always",
							bodyDirty: isBodyDirty,
							saveMode: reason,
							document: persistedDocument,
							resources,
							pageSettings,
							site,
							contentLocale,
							liveBodyDocument: liveBodyDocument ?? undefined,
							uploadUrl: documentBodyUploadUrl,
							uploadHeaders: documentBodyUploadHeaders,
						}),
						{
							reason,
							workspace: normalizedWorkspace,
							capabilities: normalizedCapabilities,
						},
					)) ??
					createPhotonStudioSaveResult({
						workspace: normalizedWorkspace,
						metadataBaseline,
						collaboration,
						expectedHeadRevisionId:
							baseSavedState.expectedHeadRevisionId ??
							normalizedWorkspace.headRevisionId ??
							null,
						saveMode: reason,
						document: persistedDocument,
						resources,
						pageSettings,
						site,
					});

				setMetadataBaseline(persistedState.metadataBaseline ?? null);
				onCollaborationChange?.(
					persistedState.collaboration ?? collaboration,
				);

				syncExternalState({
					initialDocument: persistedState.document,
					initialResources: persistedState.resources,
					initialPageSettings: persistedState.pageSettings,
					initialSite: persistedState.site,
					workspace: persistedState.workspace ?? normalizedWorkspace,
					capabilities: normalizedCapabilities,
				});
				const nextLastSavedState = createPhotonStudioSavePayload({
					workspace: clonePhotonValue(
						persistedState.workspace ?? normalizedWorkspace,
					),
					expectedAggregateVersion:
						persistedState.metadataBaseline?.expectedAggregateVersion ??
						metadataBaseline?.expectedAggregateVersion ??
						null,
					expectedHeadRevisionId:
						persistedState.expectedHeadRevisionId ??
						persistedState.workspace?.headRevisionId ??
						normalizedWorkspace.headRevisionId ??
						null,
					saveMode: persistedState.saveMode,
					document: clonePhotonValue(persistedState.document),
					resources: clonePhotonValue(persistedState.resources),
					pageSettings: clonePhotonValue(persistedState.pageSettings),
					site: clonePhotonValue(persistedState.site),
				});
				lastSavedStateRef.current = nextLastSavedState;
				setLastSavedState(nextLastSavedState);
				setLastSavedRevision(0);
				onBodyPersisted?.();
				dispatchSaveState({ type: "SAVE_SUCCESS" });

				if (reason !== "autosave") {
					toast.success("Saved successfully", {
						description: "Document changes were saved successfully.",
					});
				}
			} catch (error) {
				const responseData = readSaveResponseData(error);

				if (responseData?.metadataBaseline !== undefined) {
					setMetadataBaseline(responseData.metadataBaseline ?? null);
				}

				if (responseData?.collaboration !== undefined) {
					onCollaborationChange?.(responseData.collaboration ?? null);
				}

				if (responseData?.currentDocument) {
					replaceState(
						{
							...clonePhotonValue(persistedDocument),
							name: responseData.currentDocument.name,
							route: responseData.currentDocument.route,
							updatedAt: responseData.currentDocument.updatedAt,
						},
						clonePhotonValue(resources),
						clonePhotonValue(pageSettings),
						clonePhotonValue(site),
						{
							workspace: normalizedWorkspace,
							capabilities: normalizedCapabilities,
						},
					);
				}

				dispatchSaveState({
					type: "SAVE_FAILURE",
					message: resolvePhotonStudioSaveFailureDescription(error),
				});
				toast.error("Save failed", {
					description: resolvePhotonStudioSaveFailureDescription(error),
				});
			}
		},
		[
			canSaveDocument,
			contentLocale,
			documentBodyUploadHeaders,
			documentBodyUploadUrl,
			isBodyDirty,
			isAdmin,
			liveBodyDocument,
			metadataBaseline,
			normalizedCapabilities,
			normalizedWorkspace,
			onBodyPersisted,
			onCollaborationChange,
			onSaveDocument,
			pageSettings,
			persistedDocument,
			resources,
			saveStateInternal,
			site,
			syncExternalState,
		],
	);

	const restoreLastSavedState = useCallback(() => {
		syncExternalState({
			initialDocument: clonePhotonValue(lastSavedState.document),
			initialResources: clonePhotonValue(lastSavedState.resources),
			initialPageSettings: clonePhotonValue(
				lastSavedState.pageSettings,
			),
			initialSite: clonePhotonValue(lastSavedState.site),
			workspace: lastSavedState.workspace ?? normalizedWorkspace,
			capabilities: normalizedCapabilities,
		});
		setLastSavedRevision(0);
	}, [
		lastSavedState,
		normalizedCapabilities,
		normalizedWorkspace,
		syncExternalState,
	]);

	const restoreRecoveredDraft = useCallback(() => {
		if (!recoveredDraft) {
			return;
		}

		setRecoveredDraft(null);
		replaceState(
			clonePhotonValue(recoveredDraft.payload.document),
			clonePhotonValue(recoveredDraft.payload.resources),
			clonePhotonValue(recoveredDraft.payload.pageSettings),
			clonePhotonValue(recoveredDraft.payload.site),
			{
				workspace: normalizedWorkspace,
				capabilities: normalizedCapabilities,
			},
		);
		toast.info("Draft restored", {
			description: "Recovered your local draft after reload.",
		});
	}, [
		normalizedCapabilities,
		normalizedWorkspace,
		replaceState,
		recoveredDraft,
	]);

	const discardRecoveredDraft = useCallback(() => {
		if (!recoveredDraft) {
			return;
		}

		setRecoveredDraft(null);
		void removeStudioStorageItem(draftStorageScopeKey);
	}, [draftStorageScopeKey, recoveredDraft]);

	// Drafts live entirely in IndexedDB (see the 180ms IDB-write effect above).
	// The network is only contacted when the user clicks Save, which calls
	// `saveDocument("manual")` — there is no background autosave-to-server.
	// `autosaveEnabled` is kept as a UX hint that the local draft is up to date;
	// it no longer triggers any HTTP traffic.

	useEffect(() => {
		if (
			saveStateInternal.kind !== "saved" &&
			saveStateInternal.kind !== "error"
		) {
			return;
		}

		const timeoutId = window.setTimeout(() => {
			dispatchSaveState({ type: "RESET" });
		}, 2200);

		return () => window.clearTimeout(timeoutId);
	}, [saveStateInternal]);

	// A1/P4-profile body PRODUCER — snapshot the CURRENT live canvas body on demand
	// (the same upload-channel producer the immediate save uses), so the
	// versioned-state Document Bar "Save draft" can carry the page body into a
	// branch/server draft. Returns undefined when there is no body to capture.
	const getDraftBodySnapshot = useCallback(
		async (): Promise<PhotonDocumentBodySnapshot | undefined> =>
			preparePhotonStudioBodySnapshot({
				document: persistedDocument,
				ydoc: liveBodyDocument ?? undefined,
				locale: collaboration?.body.locale ?? contentLocale,
				uploadUrl: documentBodyUploadUrl,
				uploadHeaders: documentBodyUploadHeaders,
			}),
		[
			persistedDocument,
			liveBodyDocument,
			collaboration,
			contentLocale,
			documentBodyUploadUrl,
			documentBodyUploadHeaders,
		],
	);

	return {
		autosaveEnabled,
		canSaveDocument,
		setAutosaveEnabled,
		hasUnsavedChanges,
		lastSavedState,
		recoveredDraftAvailable: recoveredDraft !== null,
		restoreRecoveredDraft,
		discardRecoveredDraft,
		restoreLastSavedState,
		saveState,
		saveDocument,
		getDraftBodySnapshot,
		metadataBaseline,
		expectedHeadRevisionId: lastSavedState.expectedHeadRevisionId,
	};
};
