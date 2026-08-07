import type { PhotonApiTransport } from "../api/photon.service";
import {
	photonVersionedStateCommandResultSchema,
	photonVersionedStateHistoryPageSchema,
	photonVersionedStateOperationSummarySchema,
	photonVersionedStatePreviewResultSchema,
	photonVersionedStateReleaseContentSchema,
	photonVersionedStateReleaseSummarySchema,
	photonVersionedStateStaleDraftSchema,
} from "./schemas";
import type {
	PhotonVersionedStateCommandRequest,
	PhotonVersionedStateCommandResult,
	PhotonVersionedStateReleaseQuery,
	PhotonVersionedStateTransport,
} from "./types";

const trimSlashes = (value: string) => value.replace(/^\/+|\/+$/g, "");

const apiPath = (prefix: string | undefined, path: string) =>
	`/${trimSlashes(prefix ?? "/photon/v1")}/${trimSlashes(path)}`;

const toParams = (input: Record<string, unknown>) =>
	Object.fromEntries(
		Object.entries(input).filter(
			([, value]) => value !== undefined && value !== null && value !== "",
		),
	);

const objectData = (data: unknown): Record<string, unknown> =>
	typeof data === "object" && data !== null
		? (data as Record<string, unknown>)
		: {};

const nullableString = (value: unknown) =>
	typeof value === "string" ? value : null;

const nullableNonNegativeInteger = (value: unknown) =>
	typeof value === "number" && Number.isInteger(value) && value >= 0
		? value
		: null;

const errorResponse = (error: unknown) => {
	if (typeof error !== "object" || error === null) {
		return null;
	}

	const response = (error as { response?: unknown }).response;

	if (typeof response !== "object" || response === null) {
		return null;
	}

	return response as { status?: unknown; data?: unknown };
};

const normalizeRejectedCommandResult = (
	error: unknown,
): PhotonVersionedStateCommandResult | null => {
	const response = errorResponse(error);

	if (response?.status !== 409) {
		return null;
	}

	const data = objectData(response.data);
	const existingConflict = data.conflict;

	if (typeof existingConflict === "object" && existingConflict !== null) {
		return photonVersionedStateCommandResultSchema.parse({
			ok: false,
			aggregateType: nullableString(data.aggregateType) ?? undefined,
			aggregateId: nullableString(data.aggregateId) ?? undefined,
			conflict: existingConflict,
			staleDraft: data.staleDraft ?? undefined,
		});
	}

	if (
		data.code !== "photon_concurrency_conflict" &&
		data.code !== "versioned_state_concurrency_conflict"
	) {
		return null;
	}

	return photonVersionedStateCommandResultSchema.parse({
		ok: false,
		aggregateType: nullableString(data.aggregateType) ?? undefined,
		aggregateId: nullableString(data.aggregateId) ?? undefined,
		metadataBaseline: data.metadataBaseline,
		collaboration: data.collaboration,
		conflict: {
			kind: "concurrency",
			message:
				typeof data.message === "string"
					? data.message
					: "This document changed before the command completed.",
			aggregateType: nullableString(data.aggregateType),
			aggregateId: nullableString(data.aggregateId),
			expectedAggregateVersion: nullableNonNegativeInteger(
				data.expectedAggregateVersion,
			),
			actualAggregateVersion: nullableNonNegativeInteger(
				data.actualAggregateVersion,
			),
			base: data.metadataBaseline,
			mine: data.localDraft,
			theirs: data.currentDocument ?? data.currentState,
		},
		staleDraft: data.staleDraft ?? undefined,
	});
};

const interpolateEndpoint = (
	endpoint: string,
	input: Record<string, unknown>,
) =>
	endpoint.replace(/\{([A-Za-z0-9_]+)\}/g, (match, key: string) => {
		const value = input[key] ?? objectData(input.payload)[key];

		if (value === undefined || value === null || value === "") {
			throw new Error(
				`Missing versioned-state command endpoint parameter: ${key}`,
			);
		}

		return encodeURIComponent(String(value));
	});

const commandEndpoint = (
	input: PhotonVersionedStateCommandRequest,
	fallback: string,
) => interpolateEndpoint(input.endpoint ?? fallback, input);

const executeRequest = (
	api: PhotonApiTransport,
	method: NonNullable<PhotonVersionedStateCommandRequest["method"]>,
	url: string,
	data: Record<string, unknown>,
) => {
	switch (method) {
		case "GET":
			return api.get(url, { params: toParams(data) });
		case "PUT":
			return api.put(url, data);
		case "PATCH":
			return api.patch
				? api.patch(url, data)
				: api.post(url, { ...data, _method: "PATCH" });
		case "DELETE":
			return api.delete
				? api.delete(url, { data })
				: api.post(url, { ...data, _method: "DELETE" });
		case "POST":
			return api.post(url, data);
	}
};

const executeCommandRequest = async (
	api: PhotonApiTransport,
	input: PhotonVersionedStateCommandRequest,
	fallbackEndpoint: string,
) => {
	try {
		// Command-specific params travel in `payload`; flatten them to the top level
		// of the request so endpoints read them directly (e.g. add-to-release's
		// `releaseId`). Mirrors interpolateEndpoint, which also resolves params from
		// `input.payload`. The nested `payload` key itself is dropped so it never
		// leaks as an `[object Object]` query param for a GET command.
		const { payload, ...rest } = input;
		const response = await executeRequest(
			api,
			input.method ?? "POST",
			commandEndpoint(input, fallbackEndpoint),
			{ ...rest, ...objectData(payload) },
		);

		return photonVersionedStateCommandResultSchema.parse(response.data);
	} catch (error) {
		const result = normalizeRejectedCommandResult(error);

		if (result !== null) {
			return result;
		}

		throw error;
	}
};

export const createLaravelPhotonVersionedStateTransport = (
	api: PhotonApiTransport,
	config?: {
		photonPrefix?: string;
	},
): PhotonVersionedStateTransport => ({
	async history(input) {
		const response = await api.get(
			apiPath(config?.photonPrefix, "versioned-state/history"),
			{ params: toParams(input) },
		);

		return photonVersionedStateHistoryPageSchema.parse(response.data);
	},
	async preview(input) {
		const response = await api.get(
			apiPath(config?.photonPrefix, "versioned-state/preview"),
			{ params: toParams(input) },
		);

		return photonVersionedStatePreviewResultSchema.parse(response.data);
	},
	async executeCommand(input) {
		return executeCommandRequest(
			api,
			input,
			apiPath(config?.photonPrefix, "versioned-state/commands"),
		);
	},
	async restore(input) {
		return executeCommandRequest(
			api,
			input,
			apiPath(config?.photonPrefix, "versioned-state/restore"),
		);
	},
	async releases(input: PhotonVersionedStateReleaseQuery = {}) {
		const response = await api.get(
			apiPath(config?.photonPrefix, "versioned-state/releases"),
			{ params: toParams(input) },
		);

		const data = objectData(response.data);

		return photonVersionedStateReleaseSummarySchema
			.array()
			.parse(data.releases ?? response.data);
	},
	async releaseContents(releaseId) {
		const response = await api.get(
			apiPath(
				config?.photonPrefix,
				`versioned-state/releases/${encodeURIComponent(releaseId)}/contents`,
			),
		);

		const data = objectData(response.data);

		return photonVersionedStateReleaseContentSchema
			.array()
			.parse(data.contents ?? response.data);
	},
	async createRelease(input) {
		const response = await api.post(
			apiPath(config?.photonPrefix, "versioned-state/releases"),
			{ name: input.name },
		);

		return photonVersionedStateCommandResultSchema.parse(response.data);
	},
	async publishRelease(releaseId, input = {}) {
		const response = await api.post(
			apiPath(
				config?.photonPrefix,
				`versioned-state/releases/${encodeURIComponent(releaseId)}/publish`,
			),
			toParams(input),
		);

		return photonVersionedStateCommandResultSchema.parse(response.data);
	},
	async cancelRelease(releaseId, input = {}) {
		const response = await api.post(
			apiPath(
				config?.photonPrefix,
				`versioned-state/releases/${encodeURIComponent(releaseId)}/cancel`,
			),
			toParams(input),
		);

		return photonVersionedStateCommandResultSchema.parse(response.data);
	},
	async scheduleRelease(releaseId, input) {
		const response = await api.post(
			apiPath(
				config?.photonPrefix,
				`versioned-state/releases/${encodeURIComponent(releaseId)}/schedule`,
			),
			toParams(input),
		);

		return photonVersionedStateCommandResultSchema.parse(response.data);
	},
	async removeFromRelease(releaseId, aggregateType, aggregateId) {
		// DELETE the staged aggregate from the release. Falls back to a POST
		// _method override when the transport has no native delete (mirrors
		// executeRequest's DELETE handling).
		const url = apiPath(
			config?.photonPrefix,
			`versioned-state/releases/${encodeURIComponent(releaseId)}/contents/${encodeURIComponent(aggregateType)}/${encodeURIComponent(aggregateId)}`,
		);
		const response = api.delete
			? await api.delete(url, {})
			: await api.post(url, { _method: "DELETE" });

		return photonVersionedStateCommandResultSchema.parse(response.data);
	},
	async operations(input = {}) {
		const response = await api.get(
			apiPath(config?.photonPrefix, "versioned-state/operations"),
			{ params: toParams(input) },
		);

		const data = objectData(response.data);

		return photonVersionedStateOperationSummarySchema
			.array()
			.parse(data.operations ?? response.data);
	},
	async staleDraft(input) {
		const response = await api.get(
			apiPath(config?.photonPrefix, "versioned-state/stale-draft"),
			{ params: toParams(input) },
		);
		const data = objectData(response.data);
		const payload = data.staleDraft ?? response.data;

		return payload === null
			? null
			: photonVersionedStateStaleDraftSchema.parse(payload);
	},
});
