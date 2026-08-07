import assert from "node:assert/strict";
import test from "node:test";
import type { PhotonBlock } from "../types";
import {
	createPhotonYDoc,
	createPhotonYDocFromSnapshot,
	decodePhotonYDocSnapshot,
	encodePhotonYDocSnapshot,
	preparePhotonDocumentBodySave,
	readPhotonYDocBlocks,
	replacePhotonYDocBlocks,
} from "./crdt";
import { createPhotonStudioSavePayload } from "./photon-studio/persistence-helpers";

const blocks: PhotonBlock[] = [
	{
		id: "hero",
		module: "marketing-demo",
		type: "hero-spotlight",
		props: {
			title: "Snapshot title",
			eyebrow: "Foundation",
		},
	},
	{
		id: "cta",
		module: "marketing-demo",
		type: "call-to-action",
		props: {
			label: "Explore",
		},
	},
];

test("photon ydoc preserves block order and stable ids", () => {
	const ydoc = createPhotonYDoc({ blocks });

	assert.deepEqual(readPhotonYDocBlocks(ydoc), blocks);

	replacePhotonYDocBlocks(ydoc, [
		blocks[1],
		{
			...blocks[0],
			props: {
				...blocks[0].props,
				title: "Updated title",
			},
		},
	]);

	assert.deepEqual(readPhotonYDocBlocks(ydoc), [
		blocks[1],
		{
			...blocks[0],
			props: {
				...blocks[0].props,
				title: "Updated title",
			},
		},
	]);
});

test("photon ydoc snapshot stays compatible with the php snapshot envelope", () => {
	const ydoc = createPhotonYDoc({ blocks });
	const snapshot = encodePhotonYDocSnapshot(ydoc);

	assert.deepEqual(JSON.parse(snapshot), {
		format: "photon-yjs-snapshot",
		version: 1,
		root: {
			order: ["hero", "cta"],
			blocks: {
				hero: blocks[0],
				cta: blocks[1],
			},
		},
	});
	assert.deepEqual(decodePhotonYDocSnapshot(snapshot), blocks);
	assert.deepEqual(
		readPhotonYDocBlocks(createPhotonYDocFromSnapshot(snapshot)),
		blocks,
	);
});

test("preparePhotonDocumentBodySave stages the canonical snapshot and returns only the staged reference", async () => {
	const ydoc = createPhotonYDoc({ blocks });
	let capturedBody: FormData | null = null;
	let capturedHeaders: HeadersInit | undefined;

	const bodySnapshot = await preparePhotonDocumentBodySave({
		locale: "KK",
		ydoc,
		uploadUrl: "/api/temporary-uploads/v1/uploads",
		uploadHeaders: {
			Authorization: "Bearer staged-token",
		},
		fetchImpl: async (_input, init) => {
			capturedBody = init?.body as FormData;
			capturedHeaders = init?.headers;

			return new Response(
				JSON.stringify({
					upload: {
						id: "tmp-upload-42",
					},
				}),
				{
					status: 201,
					headers: {
						"Content-Type": "application/json",
					},
				},
			);
		},
	});

	assert.deepEqual(bodySnapshot, {
		locale: "kk",
		temporaryUploadId: "tmp-upload-42",
	});
	assert.deepEqual(capturedHeaders, {
		Authorization: "Bearer staged-token",
	});
	assert.ok(capturedBody instanceof FormData);
	assert.equal(capturedBody.get("context"), "photon");
	assert.equal(capturedBody.get("metadata[documentId]"), null);

	const file = capturedBody.get("file");

	assert.ok(file instanceof File);
	assert.equal(file.type, "application/json");
	assert.equal(await file.text(), encodePhotonYDocSnapshot(ydoc));
});

test("save payload helper carries an optional body snapshot without changing the rest of the contract", () => {
	const payload = createPhotonStudioSavePayload({
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "main",
			},
			headRevisionId: "rev-main-2",
		},
		expectedHeadRevisionId: "rev-main-1",
		saveMode: "manual",
		document: {
			id: "home",
			name: "Home",
			route: "/",
			updatedAt: "2026-01-01T00:00:00.000Z",
			blocks,
		},
		resources: {},
		pageSettings: {},
		site: {
			settings: {},
			regions: {},
		},
		bodySnapshot: {
			locale: "en",
			temporaryUploadId: "tmp-upload-99",
		},
	});

	assert.deepEqual(payload.bodySnapshot, {
		locale: "en",
		temporaryUploadId: "tmp-upload-99",
	});
	assert.equal(payload.expectedHeadRevisionId, "rev-main-1");
	assert.equal(payload.workspace?.headRevisionId, "rev-main-2");
});
