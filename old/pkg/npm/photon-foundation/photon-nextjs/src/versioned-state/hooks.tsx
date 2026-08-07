"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import type {
	PhotonVersionedStateAggregateRef,
	PhotonVersionedStateHistoryEntry,
	PhotonVersionedStateHistoryFilter,
	PhotonVersionedStateHistoryRequest,
	PhotonVersionedStateReleaseSummary,
	PhotonVersionedStateTransport,
} from "./types";
import {
	canLoadPhotonHistoryNextPage,
	mergePhotonHistoryPageEntries,
} from "./state-helpers";

export const usePhotonDocumentHistory = ({
	transport,
	request,
	enabled = true,
}: {
	transport?: PhotonVersionedStateTransport | null;
	request: PhotonVersionedStateHistoryRequest;
	enabled?: boolean;
}) => {
	const [entries, setEntries] = useState<PhotonVersionedStateHistoryEntry[]>([]);
	const [nextCursor, setNextCursor] = useState<string | null>(null);
	const [isLoading, setIsLoading] = useState(false);
	const [error, setError] = useState<unknown>(null);
	const requestKey = JSON.stringify(request);

	const load = useCallback(
		async (cursor?: string | null) => {
			if (!transport || !enabled) {
				return;
			}

			setIsLoading(true);
			setError(null);

			try {
				const page = await transport.history({
					...request,
					cursor: cursor ?? undefined,
				});
				setEntries((current) =>
					mergePhotonHistoryPageEntries(
						current,
						page,
						cursor ? "append" : "replace",
					),
				);
				setNextCursor(page.nextCursor ?? null);
			} catch (caught) {
				setError(caught);
			} finally {
				setIsLoading(false);
			}
		},
		[enabled, requestKey, transport],
	);

	useEffect(() => {
		void load(null);
	}, [load]);

	return {
		entries,
		nextCursor,
		isLoading,
		error,
		reload: () => load(null),
		loadMore: () => load(nextCursor),
		canLoadMore: canLoadPhotonHistoryNextPage(nextCursor),
	};
};

export const usePhotonVersionedStateReleases = ({
	transport,
	aggregate,
	enabled = true,
}: {
	transport?: PhotonVersionedStateTransport | null;
	aggregate?: PhotonVersionedStateAggregateRef | null;
	enabled?: boolean;
}) => {
	const [releases, setReleases] = useState<PhotonVersionedStateReleaseSummary[]>(
		[],
	);
	const [isLoading, setIsLoading] = useState(false);
	const [error, setError] = useState<unknown>(null);
	const aggregateKey = aggregate
		? `${aggregate.aggregateType}:${aggregate.aggregateId}`
		: "";

	const reload = useCallback(async () => {
		if (!transport || !enabled) {
			return;
		}

		setIsLoading(true);
		setError(null);

		try {
			setReleases(
				await transport.releases(
					aggregate
						? {
								aggregateType: aggregate.aggregateType,
								aggregateId: aggregate.aggregateId,
							}
						: undefined,
				),
			);
		} catch (caught) {
			setError(caught);
		} finally {
			setIsLoading(false);
		}
	}, [aggregateKey, enabled, transport]);

	useEffect(() => {
		void reload();
	}, [reload]);

	return useMemo(
		() => ({
			releases,
			isLoading,
			error,
			reload,
		}),
		[error, isLoading, releases, reload],
	);
};

export const filterPhotonHistoryEntries = (
	entries: readonly PhotonVersionedStateHistoryEntry[],
	filter: PhotonVersionedStateHistoryFilter,
) =>
	filter === "all"
		? [...entries]
		: entries.filter((entry) =>
				filter === "release"
					? Boolean(entry.releaseId)
					: entry.summary?.state === filter,
			);
