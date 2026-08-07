"use client";

import type { PhotonVersionedStateDiffInput } from "@init/photon";

const isRecord = (value: unknown): value is Record<string, unknown> =>
	typeof value === "object" && value !== null && !Array.isArray(value);

const readPath = (value: unknown, path: string): unknown =>
	path.split(".").reduce<unknown>((current, segment) => {
		if (isRecord(current) && segment in current) {
			return current[segment];
		}

		return undefined;
	}, value);

const documentPayload = (value: unknown): Record<string, unknown> => {
	if (!isRecord(value)) {
		return {};
	}

	const aggregatePayload = value.document_payload;

	if (isRecord(aggregatePayload)) {
		return aggregatePayload;
	}

	const eventPayload = value.documentPayload;

	if (isRecord(eventPayload)) {
		return eventPayload;
	}

	return value;
};

const textValue = (value: unknown): string => {
	if (value === undefined || value === null || value === "") {
		return "Not set";
	}

	if (typeof value === "string") {
		return value.trim() === "" ? "Not set" : value;
	}

	if (typeof value === "number" || typeof value === "boolean") {
		return String(value);
	}

	return JSON.stringify(value, null, 2);
};

const truncate = (value: string, limit = 180) =>
	value.length > limit ? `${value.slice(0, limit - 1)}...` : value;

const blockSummary = (payload: Record<string, unknown>) => {
	const blocks = payload.blocks;

	if (!Array.isArray(blocks)) {
		return "No body blocks";
	}

	if (blocks.length === 0) {
		return "No body blocks";
	}

	const names = blocks
		.slice(0, 4)
		.map((block) =>
			isRecord(block) && typeof block.type === "string" ? block.type : "block",
		)
		.join(", ");

	return `${blocks.length} block${blocks.length === 1 ? "" : "s"}: ${names}${blocks.length > 4 ? ", ..." : ""}`;
};

const bodyReferenceSummary = (value: unknown) => {
	const targetId = readPath(value, "body_reference.target_aggregate_id");

	return typeof targetId === "string" && targetId.trim() !== ""
		? `Linked body ${targetId}`
		: "No linked body";
};

const settingsSummary = (payload: Record<string, unknown>) => {
	const settings = payload.settings ?? payload.pageSettings;

	if (!isRecord(settings)) {
		return "No settings changes";
	}

	return `${Object.keys(settings).length} setting group${Object.keys(settings).length === 1 ? "" : "s"}`;
};

const compareRows = (input: PhotonVersionedStateDiffInput) => {
	const beforePayload = documentPayload(input.base);
	const afterPayload = documentPayload(input.compare);
	const rows = [
		{
			label: "Page name",
			before: textValue(beforePayload.name),
			after: textValue(afterPayload.name),
		},
		{
			label: "Route",
			before: textValue(beforePayload.route),
			after: textValue(afterPayload.route),
		},
		{
			label: "Page key",
			before: textValue(beforePayload.id),
			after: textValue(afterPayload.id),
		},
		{
			label: "Settings",
			before: settingsSummary(beforePayload),
			after: settingsSummary(afterPayload),
		},
		{
			label: "Body",
			before: blockSummary(beforePayload),
			after: blockSummary(afterPayload),
		},
		{
			label: "Linked body",
			before: bodyReferenceSummary(input.base),
			after: bodyReferenceSummary(input.compare),
		},
	];

	return rows.filter((row) => row.before !== row.after);
};

export const PhotonDocumentDiff = ({
	input,
}: {
	input: PhotonVersionedStateDiffInput;
}) => {
	const rows = compareRows(input);

	return (
		<div className="space-y-2" data-testid="photon-document-versioned-state-diff">
			{rows.length === 0 ? (
				<p className="rounded-xl bg-slate-50 p-3 text-sm text-slate-500">
					No document changes.
				</p>
			) : (
				rows.map((row) => (
					<div
						key={row.label}
						className="rounded-xl border border-slate-200 bg-white p-3 text-xs"
					>
						<p className="text-sm font-semibold text-slate-800">{row.label}</p>
						<div className="mt-2 grid gap-2 md:grid-cols-2">
							<div className="rounded-lg bg-slate-50 p-2 text-slate-600">
								<p className="mb-1 text-[10px] font-semibold uppercase text-slate-400">
									Before
								</p>
								<p className="whitespace-pre-wrap break-words">
									{truncate(row.before)}
								</p>
							</div>
							<div className="rounded-lg bg-slate-950 p-2 text-white">
								<p className="mb-1 text-[10px] font-semibold uppercase text-slate-400">
									After
								</p>
								<p className="whitespace-pre-wrap break-words">
									{truncate(row.after)}
								</p>
							</div>
						</div>
					</div>
				))
			)}
		</div>
	);
};
