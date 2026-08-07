import * as Y from "yjs";
import type { PhotonBlock, PhotonDocument } from "../types";
import type { PhotonDocumentBodySnapshot } from "./types";

const ROOT_KEY = "root";
const ORDER_KEY = "order";
const BLOCKS_KEY = "blocks";
const SNAPSHOT_FORMAT = "photon-yjs-snapshot";

type JsonScalar = string | number | boolean | null;
type JsonValue = JsonScalar | JsonValue[] | { [key: string]: JsonValue };
type PhotonYDocSnapshot = {
	format: typeof SNAPSHOT_FORMAT;
	version: 1;
	root: {
		order: string[];
		blocks: Record<string, PhotonBlock>;
	};
};

type PreparePhotonDocumentBodySaveOptions = {
	locale: string;
	ydoc: Y.Doc;
	uploadUrl: string;
	uploadHeaders?: HeadersInit;
	fetchImpl?: typeof fetch;
	fileName?: string;
	context?: string;
	metadata?: Record<string, string | number | boolean | null | undefined>;
};

const isRecord = (value: unknown): value is Record<string, unknown> =>
	typeof value === "object" && value !== null && !Array.isArray(value);

const normalizeLocale = (locale: string) => {
	const normalized = locale.trim().toLowerCase();

	return normalized === "" ? "en" : normalized;
};

const createYValue = (value: JsonValue): JsonValue | Y.Array<unknown> | Y.Map<unknown> => {
	if (Array.isArray(value)) {
		const array = new Y.Array<unknown>();

		array.insert(
			0,
			value.map((entry) => createYValue(entry)),
		);

		return array;
	}

	if (isRecord(value)) {
		const map = new Y.Map<unknown>();

		for (const [key, entry] of Object.entries(value)) {
			map.set(key, createYValue(entry as JsonValue));
		}

		return map;
	}

	return value;
};

const materializeYValue = (value: unknown): unknown => {
	if (value instanceof Y.Array) {
		return value.toArray().map((entry) => materializeYValue(entry));
	}

	if (value instanceof Y.Map) {
		return Object.fromEntries(
			Array.from(value.entries()).map(([key, entry]) => [
				key,
				materializeYValue(entry),
			]),
		);
	}

	return value;
};

const replaceYMap = (
	map: Y.Map<unknown>,
	value: Record<string, unknown>,
) => {
	for (const key of Array.from(map.keys())) {
		if (!(key in value)) {
			map.delete(key);
		}
	}

	for (const [key, entry] of Object.entries(value)) {
		map.set(key, createYValue(entry as JsonValue));
	}
};

const ensureRoot = (ydoc: Y.Doc) => {
	const root = ydoc.getMap<unknown>(ROOT_KEY);
	let order = root.get(ORDER_KEY);
	let blocks = root.get(BLOCKS_KEY);

	if (!(order instanceof Y.Array)) {
		order = new Y.Array<unknown>();
		root.set(ORDER_KEY, order);
	}

	if (!(blocks instanceof Y.Map)) {
		blocks = new Y.Map<unknown>();
		root.set(BLOCKS_KEY, blocks);
	}

	return {
		root,
		order: order as Y.Array<unknown>,
		blocks: blocks as Y.Map<unknown>,
	};
};

const blockToRecord = (block: PhotonBlock): Record<string, unknown> => ({
	id: block.id,
	module: block.module,
	type: block.type,
	props: block.props,
	bindings: block.bindings ?? null,
	areas: block.areas ?? null,
	localization: block.localization ?? null,
});

const recordToBlock = (value: unknown, fallbackId: string): PhotonBlock | null => {
	if (!isRecord(value)) {
		return null;
	}

	const id = typeof value.id === "string" && value.id.trim() !== "" ? value.id : fallbackId;
	const module = typeof value.module === "string" ? value.module : "";
	const type = typeof value.type === "string" ? value.type : "";

	if (module === "" || type === "") {
		return null;
	}

	const block: PhotonBlock = {
		id,
		module,
		type,
		props: isRecord(value.props) ? value.props : {},
	};

	if (isRecord(value.bindings)) {
		block.bindings = value.bindings as PhotonBlock["bindings"];
	}

	if (Array.isArray(value.areas)) {
		block.areas = value.areas as PhotonBlock["areas"];
	}

	if (isRecord(value.localization)) {
		block.localization = value.localization as PhotonBlock["localization"];
	}

	return block;
};

export const replacePhotonYDocBlocks = (
	ydoc: Y.Doc,
	blocks: PhotonBlock[],
) => {
	const { order, blocks: blocksMap } = ensureRoot(ydoc);
	const nextOrder = blocks
		.map((block) => block.id.trim())
		.filter((blockId) => blockId !== "");
	const nextIds = new Set(nextOrder);

	ydoc.transact(() => {
		order.delete(0, order.length);
		order.insert(0, nextOrder);

		for (const key of Array.from(blocksMap.keys())) {
			if (!nextIds.has(key)) {
				blocksMap.delete(key);
			}
		}

		for (const block of blocks) {
			const blockId = block.id.trim();

			if (blockId === "") {
				continue;
			}

			const existingBlockMap = blocksMap.get(blockId);
			const blockMap =
				existingBlockMap instanceof Y.Map
					? existingBlockMap
					: new Y.Map<unknown>();

			if (!(existingBlockMap instanceof Y.Map)) {
				blocksMap.set(blockId, blockMap);
			}

			replaceYMap(blockMap, blockToRecord({ ...block, id: blockId }));
		}
	});
};

export const createPhotonYDoc = (
	documentOrBlocks: Pick<PhotonDocument, "blocks"> | PhotonBlock[] = [],
) => {
	const ydoc = new Y.Doc();
	const blocks = Array.isArray(documentOrBlocks)
		? documentOrBlocks
		: documentOrBlocks.blocks;

	replacePhotonYDocBlocks(ydoc, blocks);

	return ydoc;
};

export const readPhotonYDocBlocks = (ydoc: Y.Doc): PhotonBlock[] => {
	const { order, blocks } = ensureRoot(ydoc);
	const orderedIds = order
		.toArray()
		.filter((value): value is string => typeof value === "string" && value.trim() !== "");
	const resolved: PhotonBlock[] = [];
	const seen = new Set<string>();

	for (const blockId of orderedIds) {
		const block = recordToBlock(materializeYValue(blocks.get(blockId)), blockId);

		if (block === null) {
			continue;
		}

		resolved.push(block);
		seen.add(blockId);
	}

	for (const [blockId, value] of Array.from(blocks.entries())) {
		if (seen.has(blockId)) {
			continue;
		}

		const block = recordToBlock(materializeYValue(value), blockId);

		if (block !== null) {
			resolved.push(block);
		}
	}

	return resolved;
};

export const encodePhotonYDocSnapshot = (ydoc: Y.Doc) => {
	const blocks = readPhotonYDocBlocks(ydoc);
	const snapshot: PhotonYDocSnapshot = {
		format: SNAPSHOT_FORMAT,
		version: 1,
		root: {
			order: blocks.map((block) => block.id),
			blocks: Object.fromEntries(
				blocks.map((block) => [block.id, block]),
			),
		},
	};

	return JSON.stringify(snapshot);
};

export const decodePhotonYDocSnapshot = (snapshot: string) => {
	const parsed = JSON.parse(snapshot) as Partial<PhotonYDocSnapshot>;
	const root = isRecord(parsed.root) ? parsed.root : null;
	const blocks = isRecord(root?.blocks) ? root.blocks : {};
	const order = Array.isArray(root?.order)
		? root.order.filter(
				(value): value is string =>
					typeof value === "string" && value.trim() !== "",
			)
		: [];
	const resolved: PhotonBlock[] = [];
	const seen = new Set<string>();

	for (const blockId of order) {
		const block = recordToBlock(blocks[blockId], blockId);

		if (block === null) {
			continue;
		}

		resolved.push(block);
		seen.add(blockId);
	}

	for (const [blockId, value] of Object.entries(blocks)) {
		if (seen.has(blockId)) {
			continue;
		}

		const block = recordToBlock(value, blockId);

		if (block !== null) {
			resolved.push(block);
		}
	}

	return resolved;
};

export const createPhotonYDocFromSnapshot = (snapshot: string) =>
	createPhotonYDoc(decodePhotonYDocSnapshot(snapshot));

export const preparePhotonDocumentBodySave = async ({
	locale,
	ydoc,
	uploadUrl,
	uploadHeaders,
	fetchImpl: providedFetchImpl,
	fileName = "document-body.json",
	context = "photon",
	metadata,
}: PreparePhotonDocumentBodySaveOptions): Promise<PhotonDocumentBodySnapshot> => {
	const fetchImpl = providedFetchImpl ?? fetch;
	const body = new FormData();

	body.set(
		"file",
		new File([encodePhotonYDocSnapshot(ydoc)], fileName, {
			type: "application/json",
		}),
	);
	body.set("context", context);

	for (const [key, value] of Object.entries(metadata ?? {})) {
		if (value === null || value === undefined) {
			continue;
		}

		body.set(`metadata[${key}]`, String(value));
	}

	const response = await fetchImpl(uploadUrl, {
		method: "POST",
		headers: uploadHeaders,
		body,
	});

	if (!response.ok) {
		throw new Error(`Failed to stage Photon document body snapshot (${response.status}).`);
	}

	const payload = (await response.json()) as {
		id?: unknown;
		upload?: {
			id?: unknown;
		};
	};
	const temporaryUploadId =
		typeof payload.upload?.id === "string"
			? payload.upload.id
			: typeof payload.id === "string"
				? payload.id
				: null;

	if (temporaryUploadId === null || temporaryUploadId.trim() === "") {
		throw new Error("Temporary upload response is missing upload.id.");
	}

	return {
		locale: normalizeLocale(locale),
		temporaryUploadId,
	};
};
