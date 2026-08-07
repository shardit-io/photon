import type {
	PhotonVersionedStateDefinition,
	PhotonVersionedStateLens,
} from "@init/photon";

export type PhotonVersionedStateAggregateRef = {
	aggregateType: string;
	aggregateId: string;
	documentKey?: string | null;
	pageKey?: string | null;
};

export type PhotonVersionedStateHistoryFilter =
	| "all"
	| "draft"
	| "published"
	| "release";

export type PhotonVersionedStateHistoryRequest =
	PhotonVersionedStateAggregateRef & {
		filter?: PhotonVersionedStateHistoryFilter;
		limit?: number;
		cursor?: string | null;
		releaseId?: string | null;
	};

export type PhotonVersionedStateHistoryEntry = {
	id: string;
	aggregateType: string;
	aggregateId: string;
	aggregateVersion: number;
	eventType: string;
	label?: string | null;
	recordedAt?: string | null;
	actorLabel?: string | null;
	releaseId?: string | null;
	operationId?: string | null;
	isLegacyImported?: boolean;
	isCorrection?: boolean;
	isRestore?: boolean;
	summary?: Record<string, unknown>;
	payload?: unknown;
};

export type PhotonVersionedStateHistoryPage = {
	entries: PhotonVersionedStateHistoryEntry[];
	nextCursor?: string | null;
};

export type PhotonVersionedStatePreviewRequest =
	PhotonVersionedStateAggregateRef & {
		lens: Extract<PhotonVersionedStateLens, "revision" | "release" | "time">;
		revisionId?: string | null;
		releaseId?: string | null;
		timestamp?: string | null;
	};

export type PhotonVersionedStatePreviewResult = {
	lens: PhotonVersionedStatePreviewRequest["lens"];
	readonly: true;
	aggregateType: string;
	aggregateId: string;
	state: unknown;
	baseState?: unknown;
	/** Materialized staged payload (release lens) — diffable against currentState. */
	releasePayload?: unknown;
	currentState?: unknown;
	historyEntry?: PhotonVersionedStateHistoryEntry | null;
};

export type PhotonVersionedStateCommandRequest =
	PhotonVersionedStateAggregateRef & {
		command: string;
		method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
		endpoint?: string;
		payload?: Record<string, unknown>;
		expectedAggregateVersion?: number | null;
		expectedHeadRevisionId?: string | null;
		lastRecordedEventId?: string | null;
	};

export type PhotonVersionedStateCommandResult = {
	ok: boolean;
	aggregateType?: string;
	aggregateId?: string;
	aggregateVersion?: number | null;
	lastRecordedEventId?: string | null;
	operationId?: string | null;
	metadataBaseline?: unknown;
	collaboration?: unknown;
	conflict?: PhotonVersionedStateConflictState | null;
	staleDraft?: PhotonVersionedStateStaleDraftState | null;
};

export type PhotonVersionedStateReleaseSummary = {
	id: string;
	name: string;
	status: "draft" | "scheduled" | "cancelled" | "published" | string;
	aggregateVersion?: number | null;
	scheduledFor?: string | null;
	publishedAt?: string | null;
	contentsCount?: number;
};

export type PhotonVersionedStateReleaseContent = {
	releaseId: string;
	aggregateType: string;
	aggregateId: string;
	summary?: Record<string, unknown>;
};

export type PhotonVersionedStateReleaseQuery = {
	status?: string | null;
	aggregateType?: string | null;
	aggregateId?: string | null;
};

export type PhotonVersionedStateOperationSummary = {
	id: string;
	kind: string;
	status: string;
	label?: string | null;
	startedAt?: string | null;
	updatedAt?: string | null;
	progress?: Record<string, unknown>;
	reversible?: boolean;
};

export type PhotonVersionedStateConflictState = {
	kind: "concurrency";
	message: string;
	aggregateType?: string | null;
	aggregateId?: string | null;
	expectedAggregateVersion?: number | null;
	actualAggregateVersion?: number | null;
	base?: unknown;
	mine?: unknown;
	theirs?: unknown;
};

export type PhotonVersionedStateStaleDraftState = {
	mode: "ignored" | "auto_rebase" | "merge_required" | "manual_rebase_required";
	aggregateType: string;
	aggregateId: string;
	releaseId?: string | null;
	draftChangedPaths: string[];
	releasedChangedPaths: string[];
	strictMode?: boolean;
	surface?: {
		base: unknown;
		current: unknown;
		draft: unknown;
	};
};

export type PhotonVersionedStateTransport = {
	history(
		input: PhotonVersionedStateHistoryRequest,
	): Promise<PhotonVersionedStateHistoryPage>;
	preview(
		input: PhotonVersionedStatePreviewRequest,
	): Promise<PhotonVersionedStatePreviewResult>;
	executeCommand(
		input: PhotonVersionedStateCommandRequest,
	): Promise<PhotonVersionedStateCommandResult>;
	restore(
		input: PhotonVersionedStateCommandRequest & { revisionId: string },
	): Promise<PhotonVersionedStateCommandResult>;
	releases(
		input?: PhotonVersionedStateReleaseQuery,
	): Promise<PhotonVersionedStateReleaseSummary[]>;
	releaseContents(
		releaseId: string,
	): Promise<PhotonVersionedStateReleaseContent[]>;
	createRelease(input: {
		name: string;
	}): Promise<PhotonVersionedStateCommandResult>;
	publishRelease(
		releaseId: string,
		input?: { expectedAggregateVersion?: number | null },
	): Promise<PhotonVersionedStateCommandResult>;
	cancelRelease(
		releaseId: string,
		input?: {
			reason?: string | null;
			expectedAggregateVersion?: number | null;
		},
	): Promise<PhotonVersionedStateCommandResult>;
	scheduleRelease(
		releaseId: string,
		input: {
			scheduledFor: string;
			expectedAggregateVersion?: number | null;
		},
	): Promise<PhotonVersionedStateCommandResult>;
	removeFromRelease(
		releaseId: string,
		aggregateType: string,
		aggregateId: string,
	): Promise<PhotonVersionedStateCommandResult>;
	operations(input?: {
		aggregateType?: string | null;
		aggregateId?: string | null;
	}): Promise<PhotonVersionedStateOperationSummary[]>;
	staleDraft(
		input: PhotonVersionedStateAggregateRef & {
			releaseId?: string | null;
		},
	): Promise<PhotonVersionedStateStaleDraftState | null>;
};

export type PhotonVersionedStateStudioModuleOptions = {
	modules?: readonly PhotonVersionedStateDefinition[];
	serviceKey?: string;
};
