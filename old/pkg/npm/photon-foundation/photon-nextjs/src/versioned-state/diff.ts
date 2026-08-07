export type PhotonStructuredDiffEntry = {
	path: string;
	kind: "added" | "removed" | "changed";
	before?: unknown;
	after?: unknown;
};

const isRecord = (value: unknown): value is Record<string, unknown> =>
	typeof value === "object" && value !== null && !Array.isArray(value);

const pathFor = (prefix: string, key: string) =>
	prefix === "" ? key : `${prefix}.${key}`;

export const createPhotonStructuredDiff = (
	before: unknown,
	after: unknown,
	prefix = "",
): PhotonStructuredDiffEntry[] => {
	if (Object.is(before, after)) {
		return [];
	}

	if (!isRecord(before) || !isRecord(after)) {
		return [
			{
				path: prefix || "$",
				kind: before === undefined ? "added" : after === undefined ? "removed" : "changed",
				before,
				after,
			},
		];
	}

	const keys = new Set([...Object.keys(before), ...Object.keys(after)]);
	const entries: PhotonStructuredDiffEntry[] = [];

	for (const key of [...keys].sort()) {
		if (!(key in before)) {
			entries.push({
				path: pathFor(prefix, key),
				kind: "added",
				after: after[key],
			});
			continue;
		}

		if (!(key in after)) {
			entries.push({
				path: pathFor(prefix, key),
				kind: "removed",
				before: before[key],
			});
			continue;
		}

		entries.push(
			...createPhotonStructuredDiff(
				before[key],
				after[key],
				pathFor(prefix, key),
			),
		);
	}

	return entries;
};

export const mapPhotonSaveErrorToConflict = (error: unknown) => {
	const responseData =
		typeof error === "object" && error !== null
			? (error as { response?: { data?: unknown } }).response?.data
			: null;

	if (typeof responseData !== "object" || responseData === null) {
		return null;
	}

	const data = responseData as Record<string, unknown>;

	if (data.code !== "photon_concurrency_conflict") {
		return null;
	}

	return {
		kind: "concurrency" as const,
		message:
			typeof data.message === "string"
				? data.message
				: "This document changed before the save completed.",
		aggregateType:
			typeof data.aggregateType === "string" ? data.aggregateType : null,
		aggregateId: typeof data.aggregateId === "string" ? data.aggregateId : null,
		expectedAggregateVersion:
			typeof data.expectedAggregateVersion === "number"
				? data.expectedAggregateVersion
				: null,
		actualAggregateVersion:
			typeof data.actualAggregateVersion === "number"
				? data.actualAggregateVersion
				: null,
		theirs: data.currentDocument,
	};
};
