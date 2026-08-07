import assert from "node:assert/strict";
import test from "node:test";
import {
	canSavePhotonStudioDocument,
	createPhotonStudioSavePayload,
	createPhotonStudioSiteSettingChangeContext,
	getDefaultPhotonAutosaveEnabled,
	getPhotonStudioFingerprint,
	parsePersistedDraft,
	preparePhotonStudioCreatePageInput,
	preparePhotonStudioSavePayload,
	resolvePhotonStudioRecoveredDraft,
	resolvePhotonStudioDraftStorageKey,
	resolvePhotonStudioWorkspaceKey,
} from "./persistence-helpers";

const document = {
	id: "home",
	name: "Home",
	route: "/",
	updatedAt: "2026-01-01T00:00:00.000Z",
	blocks: [],
};

test("autosave is disabled by default", () => {
	assert.equal(getDefaultPhotonAutosaveEnabled(), false);
});

test("readonly revision workspaces cannot be saved", () => {
	assert.equal(
		canSavePhotonStudioDocument({
			isAdmin: true,
			workspace: {
				ref: {
					profileId: "profile-a",
					branch: "release",
					revisionId: "rev-42",
				},
			},
			capabilities: {
				canEdit: false,
				canCommit: false,
				isReadonlyRevision: true,
			},
		}),
		false,
	);
});

test("fingerprints are workspace-aware so branches keep independent dirty state", () => {
	const mainWorkspace = {
		ref: {
			profileId: "profile-a",
			branch: "main",
		},
		headRevisionId: "rev-main-1",
	};
	const featureWorkspace = {
		ref: {
			profileId: "profile-a",
			branch: "feature/redesign",
		},
		headRevisionId: "rev-feature-1",
	};
	const mainFingerprint = getPhotonStudioFingerprint(
		document,
		{},
		{},
		{
			settings: {},
			regions: {},
		},
		mainWorkspace,
	);
	const featureFingerprint = getPhotonStudioFingerprint(
		document,
		{},
		{},
		{
			settings: {},
			regions: {},
		},
		featureWorkspace,
	);

	assert.notEqual(mainFingerprint, featureFingerprint);
	assert.equal(
		resolvePhotonStudioWorkspaceKey(mainWorkspace),
		"profile-a:main:head",
	);
});

test("workspace head changes do not invalidate the studio fingerprint", () => {
	const previousHeadFingerprint = getPhotonStudioFingerprint(
		document,
		{},
		{},
		{
			settings: {},
			regions: {},
		},
		{
			ref: {
				profileId: "profile-a",
				branch: "main",
			},
			headRevisionId: "rev-main-1",
		},
	);
	const updatedHeadFingerprint = getPhotonStudioFingerprint(
		document,
		{},
		{},
		{
			settings: {},
			regions: {},
		},
		{
			ref: {
				profileId: "profile-a",
				branch: "main",
			},
			headRevisionId: "rev-main-2",
		},
	);

	assert.equal(previousHeadFingerprint, updatedHeadFingerprint);
});

test("draft storage keys are namespaced by workspace identity", () => {
	const draftKeyA = resolvePhotonStudioDraftStorageKey({
		baseKey: "photon:draft",
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "main",
			},
			headRevisionId: "rev-1",
		},
	});
	const draftKeyB = resolvePhotonStudioDraftStorageKey({
		baseKey: "photon:draft",
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "feature/redesign",
			},
			headRevisionId: "rev-5",
		},
	});

	assert.equal(draftKeyA, "photon:draft:profile-a:main:head");
	assert.equal(
		draftKeyB,
		"photon:draft:profile-a:feature/redesign:head",
	);
	assert.notEqual(draftKeyA, draftKeyB);
});

test("persisted draft envelopes retain workspace keys", () => {
	const parsed = parsePersistedDraft(
		JSON.stringify({
			workspaceKey: "profile-a:feature/redesign:head",
			document,
			resources: {
				record: {
					title: "Draft",
				},
			},
			pageSettings: {
				seo: {
					title: "Draft",
				},
			},
			site: {
				settings: {},
				regions: {},
			},
		}),
		document.updatedAt,
	);

	assert.equal(parsed?.workspaceKey, "profile-a:feature/redesign:head");
	assert.deepEqual(parsed?.payload.document, document);
	assert.deepEqual(parsed?.payload.resources, {
		record: {
			title: "Draft",
		},
	});
});

test("recovered drafts are offered only when they differ from the server state", () => {
	const workspace = {
		ref: {
			profileId: "profile-a",
			branch: "main",
		},
		headRevisionId: "rev-main-1",
	};
	const storedDraft = parsePersistedDraft(
		JSON.stringify({
			workspaceKey: "profile-a:main:head",
			document: {
				...document,
				name: "Recovered draft",
			},
		}),
		document.updatedAt,
	);
	const initialStateFingerprint = getPhotonStudioFingerprint(
		document,
		{},
		{},
		{
			settings: {},
			regions: {},
		},
		workspace,
	);

	assert.equal(
		resolvePhotonStudioRecoveredDraft({
			storedDraft,
			workspace,
			workspaceKey: "profile-a:main:head",
			initialStateFingerprint,
			canSaveDocument: true,
			contentRevision: 0,
		}),
		storedDraft,
	);
	assert.equal(
		resolvePhotonStudioRecoveredDraft({
			storedDraft: parsePersistedDraft(
				JSON.stringify({
					workspaceKey: "profile-a:main:head",
					document,
				}),
				document.updatedAt,
			),
			workspace,
			workspaceKey: "profile-a:main:head",
			initialStateFingerprint,
			canSaveDocument: true,
			contentRevision: 0,
		}),
		null,
	);
});

test("recovered drafts are ignored when the workspace changed or editing is blocked", () => {
	const workspace = {
		ref: {
			profileId: "profile-a",
			branch: "main",
		},
		headRevisionId: "rev-main-1",
	};
	const storedDraft = parsePersistedDraft(
		JSON.stringify({
			workspaceKey: "profile-a:feature/redesign:head",
			document: {
				...document,
				name: "Recovered draft",
			},
		}),
		document.updatedAt,
	);
	const initialStateFingerprint = getPhotonStudioFingerprint(
		document,
		{},
		{},
		{
			settings: {},
			regions: {},
		},
		workspace,
	);

	assert.equal(
		resolvePhotonStudioRecoveredDraft({
			storedDraft,
			workspace,
			workspaceKey: "profile-a:main:head",
			initialStateFingerprint,
			canSaveDocument: true,
			contentRevision: 0,
		}),
		null,
	);
	assert.equal(
		resolvePhotonStudioRecoveredDraft({
			storedDraft: parsePersistedDraft(
				JSON.stringify({
					workspaceKey: "profile-a:main:head",
					document: {
						...document,
						name: "Recovered draft",
					},
				}),
				document.updatedAt,
			),
			workspace,
			workspaceKey: "profile-a:main:head",
			initialStateFingerprint,
			canSaveDocument: false,
			contentRevision: 0,
		}),
		null,
	);
	assert.equal(
		resolvePhotonStudioRecoveredDraft({
			storedDraft: parsePersistedDraft(
				JSON.stringify({
					workspaceKey: "profile-a:main:head",
					document: {
						...document,
						name: "Recovered draft",
					},
				}),
				document.updatedAt,
			),
			workspace,
			workspaceKey: "profile-a:main:head",
			initialStateFingerprint,
			canSaveDocument: true,
			contentRevision: 2,
		}),
		null,
	);
});

test("save payloads keep optimistic concurrency separate from workspace identity", () => {
	const autosavePayload = createPhotonStudioSavePayload({
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "main",
			},
			headRevisionId: "rev-main-2",
		},
		expectedAggregateVersion: 7,
		expectedHeadRevisionId: "rev-main-1",
		saveMode: "autosave",
		document,
		resources: {
			record: {
				title: "Draft",
			},
		},
		pageSettings: {},
		site: {
			settings: {},
			regions: {},
		},
	});
	const manualPayload = createPhotonStudioSavePayload({
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "main",
			},
			headRevisionId: "rev-main-2",
		},
		saveMode: "manual",
		document,
		resources: {},
		pageSettings: {},
		site: {
			settings: {},
			regions: {},
		},
	});

	assert.equal(autosavePayload.saveMode, "autosave");
	assert.equal(autosavePayload.expectedAggregateVersion, 7);
	assert.equal(autosavePayload.expectedHeadRevisionId, "rev-main-1");
	assert.equal(autosavePayload.workspace?.headRevisionId, "rev-main-2");
	assert.equal(manualPayload.saveMode, "manual");
	assert.equal(manualPayload.expectedAggregateVersion, null);
	assert.equal(manualPayload.expectedHeadRevisionId, "rev-main-2");
});

test("site setting change payloads receive the updated site snapshot and workspace metadata", () => {
	const context = createPhotonStudioSiteSettingChangeContext({
		path: "design.header.sticky",
		value: true,
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "feature/redesign",
			},
			headRevisionId: "rev-feature-2",
		},
		metadataBaseline: {
			documentId: "home",
			expectedAggregateVersion: 12,
			expectedHeadRevisionId: "rev-feature-1",
		},
		expectedHeadRevisionId: "rev-feature-1",
		document,
		resources: {},
		pageSettings: {
			seo: {
				title: "Home",
			},
		},
		site: {
			settings: {},
			regions: {},
		},
		currentPage: {
			key: "home",
			name: "Home",
			kind: "page",
			route: "/",
			canOpen: true,
			canDuplicate: true,
			isDynamic: false,
		},
	});

	assert.equal(context.saveMode, "manual");
	assert.equal(context.expectedAggregateVersion, 12);
	assert.equal(context.expectedHeadRevisionId, "rev-feature-1");
	assert.equal(context.workspace?.ref.branch, "feature/redesign");
	assert.deepEqual(context.site.settings, {
		design: {
			header: {
				sticky: true,
			},
		},
	});
	assert.deepEqual(context.currentPage, {
		key: "home",
		name: "Home",
		kind: "page",
		route: "/",
		canOpen: true,
		canDuplicate: true,
		isDynamic: false,
	});
});

test("shared studio save preparation stages a body snapshot through the package-owned flow", async () => {
	let capturedBody: FormData | null = null;
	const payload = await preparePhotonStudioSavePayload({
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
			...document,
			blocks: [
				{
					id: "hero",
					module: "marketing-demo",
					type: "hero-spotlight",
					props: {
						title: "Snapshot title",
					},
				},
			],
		},
		resources: {},
		pageSettings: {},
		site: {
			settings: {},
			regions: {},
		},
		contentLocale: "kk",
		fetchImpl: async (_input, init) => {
			capturedBody = init?.body as FormData;

			return new Response(
				JSON.stringify({
					upload: {
						id: "tmp-save-42",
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

	assert.deepEqual(payload.bodySnapshot, {
		locale: "kk",
		temporaryUploadId: "tmp-save-42",
	});
	assert.ok(capturedBody instanceof FormData);
	assert.equal(capturedBody.get("context"), "photon");
	assert.equal(capturedBody.get("metadata[documentId]"), "home");
});

test("shared studio save preparation skips body uploads when the collaboration room is clean", async () => {
	const payload = await preparePhotonStudioSavePayload({
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "main",
			},
			headRevisionId: "rev-main-2",
		},
		metadataBaseline: {
			documentId: "home",
			expectedAggregateVersion: 9,
			expectedHeadRevisionId: "rev-main-1",
		},
		collaboration: {
			provider: {
				kind: "broadcast-channel",
				room: "document-body:home:en",
				token: "token-1",
				rejoinPolicy: "session-authoritative-lww",
			},
			body: {
				documentId: "home",
				bodyAggregateId: "body-home",
				locale: "en",
				countedEventAggregate: "document_body",
			},
			presence: {
				self: {
					id: "user-1",
					type: "user",
					label: "User One",
				},
				initialParticipants: [],
				offlineAfterMs: 15_000,
				showEditingTarget: true,
			},
		},
		persistBody: "if-dirty",
		bodyDirty: false,
		saveMode: "manual",
		document: {
			...document,
			blocks: [
				{
					id: "hero",
					module: "marketing-demo",
					type: "hero-spotlight",
					props: {
						title: "Still synced",
					},
				},
			],
		},
		resources: {},
		pageSettings: {},
		site: {
			settings: {},
			regions: {},
		},
		contentLocale: "kk",
		fetchImpl: async () => {
			throw new Error("body upload should be skipped when bodyDirty=false");
		},
	});

	assert.equal(payload.expectedAggregateVersion, 9);
	assert.equal(payload.bodySnapshot, undefined);
});

test("shared studio create preparation stages duplicate-page bodies and skips blank pages", async () => {
	let capturedBody: FormData | null = null;
	const duplicated = await preparePhotonStudioCreatePageInput({
		name: "About",
		route: "/about",
		duplicateCurrent: true,
		document: {
			...document,
			blocks: [
				{
					id: "hero",
					module: "marketing-demo",
					type: "hero-spotlight",
					props: {
						title: "Duplicate me",
					},
				},
			],
		},
		contentLocale: "en",
		fetchImpl: async (_input, init) => {
			capturedBody = init?.body as FormData;

			return new Response(
				JSON.stringify({
					upload: {
						id: "tmp-create-24",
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
	const blank = await preparePhotonStudioCreatePageInput({
		name: "Blank",
		route: "/blank",
		duplicateCurrent: false,
		document,
		contentLocale: "en",
	});

	assert.deepEqual(duplicated.bodySnapshot, {
		locale: "en",
		temporaryUploadId: "tmp-create-24",
	});
	assert.ok(capturedBody instanceof FormData);
	assert.equal(capturedBody.get("metadata[documentId]"), "home");
	assert.equal(blank.bodySnapshot, undefined);
});
