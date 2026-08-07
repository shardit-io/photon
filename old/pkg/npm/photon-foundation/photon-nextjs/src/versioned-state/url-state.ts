import type { PhotonVersionedStateLens } from "@init/photon";

export type PhotonVersionedStateUrlState = {
	lens?: PhotonVersionedStateLens;
	revisionId?: string | null;
	releaseId?: string | null;
	timestamp?: string | null;
};

export const PHOTON_VERSIONED_STATE_QUERY_KEYS = {
	lens: "vsLens",
	revisionId: "vsRevision",
	releaseId: "vsRelease",
	timestamp: "vsTime",
} as const;

const lenses = new Set<PhotonVersionedStateLens>([
	"current",
	"draft",
	"local-draft",
	"release",
	"revision",
	"time",
]);

export const normalizePhotonVersionedStateLens = (
	value: string | null | undefined,
): PhotonVersionedStateLens | undefined =>
	value && lenses.has(value as PhotonVersionedStateLens)
		? (value as PhotonVersionedStateLens)
		: undefined;

export const parsePhotonVersionedStateUrlState = (
	search: string | URLSearchParams,
): PhotonVersionedStateUrlState => {
	const params =
		typeof search === "string" ? new URLSearchParams(search) : search;

	return {
		lens: normalizePhotonVersionedStateLens(
			params.get(PHOTON_VERSIONED_STATE_QUERY_KEYS.lens),
		),
		revisionId: params.get(PHOTON_VERSIONED_STATE_QUERY_KEYS.revisionId),
		releaseId: params.get(PHOTON_VERSIONED_STATE_QUERY_KEYS.releaseId),
		timestamp: params.get(PHOTON_VERSIONED_STATE_QUERY_KEYS.timestamp),
	};
};

export const writePhotonVersionedStateUrlState = (
	params: URLSearchParams,
	state: PhotonVersionedStateUrlState,
) => {
	const next = new URLSearchParams(params);
	const write = (
		key: keyof typeof PHOTON_VERSIONED_STATE_QUERY_KEYS,
		value: string | null | undefined,
	) => {
		const queryKey = PHOTON_VERSIONED_STATE_QUERY_KEYS[key];

		if (value === null || value === undefined || value === "") {
			next.delete(queryKey);
			return;
		}

		next.set(queryKey, value);
	};

	write("lens", state.lens);
	write("revisionId", state.revisionId);
	write("releaseId", state.releaseId);
	write("timestamp", state.timestamp);

	return next;
};

export const mergePhotonVersionedStateUrlState = (
	search: string,
	state: PhotonVersionedStateUrlState,
) => writePhotonVersionedStateUrlState(new URLSearchParams(search), state);

export const isPhotonVersionedStateReadonlyLens = (
	lens: PhotonVersionedStateLens | null | undefined,
) => lens === "revision" || lens === "time" || lens === "release";
