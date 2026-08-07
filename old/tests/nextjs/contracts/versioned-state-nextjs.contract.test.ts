import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";
import { pathToFileURL } from "node:url";
import { readSource, resolveSourcePath } from "./support/source-paths";

const importSource = async <T>(relativePath: string): Promise<T> =>
	import(pathToFileURL(resolveSourcePath(relativePath)).href) as Promise<T>;

const readFiles = (root: string): string[] => {
	const entries = fs.readdirSync(root, { withFileTypes: true });
	const files: string[] = [];

	for (const entry of entries) {
		const absolute = path.join(root, entry.name);

		if (entry.isDirectory()) {
			files.push(...readFiles(absolute));
		} else if (entry.isFile()) {
			files.push(absolute);
		}
	}

	return files;
};

test("@init/photon-nextjs/versioned-state is a generic package subpath", () => {
	const packageJson = JSON.parse(
		readSource("pkg/npm/photon-foundation/photon-nextjs/package.json"),
	) as { exports: Record<string, unknown>; scripts: Record<string, string> };
	const sourceRoot = resolveSourcePath(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state",
	);
	const sources = readFiles(sourceRoot)
		.filter((file) => /\.(ts|tsx)$/u.test(file))
		.map((file) => fs.readFileSync(file, "utf8"))
		.join("\n");

	assert.ok(packageJson.exports["./versioned-state"]);
	assert.match(packageJson.scripts.build, /src\/versioned-state\.ts/);
	assert.doesNotMatch(
		sources,
		/@init\/publication|@init\/commerce|@init\/auth/,
	);
	assert.match(sources, /createLaravelPhotonVersionedStateTransport/);
	assert.match(sources, /PhotonVersionedStateStudioPanel/);
	assert.match(sources, /renderer={module\?\.diff}/);
	assert.match(sources, /photon-versioned-module-diff/);
	assert.match(sources, /photonDocumentVersionedStateModule/);
	assert.doesNotMatch(
		sources,
		/serverDrafts|localDrafts|staleDrafts|capabilities\.releases/,
	);
	assert.match(sources, /capabilities\.serverDraft/);
	assert.match(sources, /capabilities\.release/);
});

test("public runtime does not import Studio versioned-state surfaces", () => {
	const publicClient = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/public-client.tsx",
	);
	const publicPhoton = readSource(
		"pkg/npm/photon-foundation/photon/src/public.tsx",
	);

	assert.doesNotMatch(
		publicClient,
		/versioned-state|VersionedState|HistoryPanel/,
	);
	assert.doesNotMatch(
		publicPhoton,
		/PhotonVersionedStateStudioPanel|HistoryPanel/,
	);
});

test("demo and tests apps compose transport and modules only", () => {
	const appConfig = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/app-config.ts",
	);
	const clientApp = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/client-app.tsx",
	);
	const studioModule = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/module.ts",
	);
	const publicationAppModule = readSource(
		"pkg/npm/publication-foundation/publication-photon/src/app.ts",
	);

	assert.match(
		appConfig,
		/versionedState\?: readonly PhotonVersionedStateDefinition\[\]/,
	);
	assert.match(appConfig, /module\.versionedState/);
	assert.match(clientApp, /adminVersionedState/);
	assert.match(clientApp, /app\.config\.versionedState/);
	assert.match(studioModule, /versionedState: \[/);
	assert.match(studioModule, /photonDocumentVersionedStateModule/);
	assert.match(publicationAppModule, /publicationVersionedStateModule/);

	for (const appSourcePath of [
		"../demo/nextjs/src/application/photon/runtime/app.ts",
		"nextjs/src/application/photon/runtime/app.ts",
	]) {
		const source = readSource(appSourcePath);

		assert.match(source, /apiOrigin: getBackendOriginUrl\(\)/);
		assert.match(source, /createLaravelPhotonVersionedStateTransport\(api\)/);
		assert.match(source, /createPhotonVersionedStateStudioModule\(\)/);
		assert.match(source, /createPublicationPhotonAppModule\(\)/);
		assert.doesNotMatch(
			source,
			/PhotonHistoryPanel|PhotonVersionedStateStudioPanel/,
		);
	}
});

test("browser Studio transports receive a browser-reachable Laravel origin", () => {
	for (const apiSourcePath of [
		"../demo/nextjs/src/application/api/backend-api.ts",
		"nextjs/src/application/api/backend-api.ts",
	]) {
		const source = readSource(apiSourcePath);

		assert.match(source, /resolveBackendOriginUrl/);
		// The backend origin resolves through the env precedence chain:
		// API_ENDPOINT (server-only, e.g. host.docker.internal in Docker dev) ->
		// NEXT_PUBLIC_API_ENDPOINT (browser-reachable) -> getApiBaseUrl() (default).
		// Whitespace-tolerant so Biome's multi-line formatting can't break it.
		assert.match(
			source,
			/process\.env\.API_ENDPOINT\s*\?\?\s*process\.env\.NEXT_PUBLIC_API_ENDPOINT\s*\?\?\s*getApiBaseUrl\(\)/,
		);
		assert.doesNotMatch(source, /resolveBackendOriginUrl\(getApiBaseUrl\(\)\)/);
	}
});

test("event-sourced default document pages stay editable without profile workspace", () => {
	const hostPage = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/host/page.tsx",
	);
	const studioSurface = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-studio-surface.tsx",
	);

	assert.match(hostPage, /hasEventSourcedDocumentWorkspace/);
	assert.match(hostPage, /resolvedPage\.metadataBaseline\?\.documentId/);
	assert.match(
		studioSurface,
		/currentWorkspace \?\? workspaceDashboardWorkspace \?\? page\.workspace/,
	);
	assert.match(
		studioSurface,
		/currentWorkspace \|\| workspaceDashboardWorkspace[\s\S]*workspaceDashboard\?\.capabilities \?\? page\.capabilities[\s\S]*: page\.capabilities/,
	);
});

test("Next apps do not add a generic versioned-state command proxy route", () => {
	for (const sourceRoot of [
		resolveSourcePath("../demo/nextjs/src"),
		resolveSourcePath("nextjs/src"),
	]) {
		const routeFiles = readFiles(sourceRoot).filter((file) =>
			file.endsWith("route.ts"),
		);
		const routeList = routeFiles.join("\n");

		assert.doesNotMatch(routeList, /api\/backend|versioned-state|commands/);
	}
});

test("URL lenses normalize readonly revision, time, and release modes", async () => {
	const urlState = await importSource<
		typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/versioned-state/url-state.ts")
	>("pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/url-state.ts");

	assert.equal(
		urlState.normalizePhotonVersionedStateLens("revision"),
		"revision",
	);
	assert.equal(urlState.normalizePhotonVersionedStateLens("bad"), undefined);
	assert.equal(urlState.isPhotonVersionedStateReadonlyLens("time"), true);
	assert.equal(urlState.isPhotonVersionedStateReadonlyLens("current"), false);

	const parsed = urlState.parsePhotonVersionedStateUrlState(
		new URLSearchParams("vsLens=release&vsRelease=release-1"),
	);
	assert.deepEqual(parsed, {
		lens: "release",
		releaseId: "release-1",
		revisionId: null,
		timestamp: null,
	});
});

test("versioned-state pure helpers cover pagination and readonly action guards", async () => {
	const helpers = await importSource<
		typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/versioned-state/state-helpers.ts")
	>(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/state-helpers.ts",
	);

	assert.deepEqual(
		helpers
			.mergePhotonHistoryPageEntries(
				[
					{
						id: "event-1",
						aggregateType: "document",
						aggregateId: "doc-1",
						aggregateVersion: 1,
						eventType: "Created",
					},
				],
				{
					entries: [
						{
							id: "event-2",
							aggregateType: "document",
							aggregateId: "doc-1",
							aggregateVersion: 2,
							eventType: "Updated",
						},
					],
				},
				"append",
			)
			.map((entry) => entry.id),
		["event-1", "event-2"],
	);
	assert.equal(helpers.canLoadPhotonHistoryNextPage("10"), true);
	assert.equal(helpers.canLoadPhotonHistoryNextPage(""), false);
	assert.deepEqual(
		helpers.resolvePhotonVersionedStateActionGuard({
			readonly: true,
			command: {
				id: "restore",
				kind: "restore",
				label: "Restore",
			},
		}),
		{
			allowed: false,
			reason: "readonly",
			message: "This lens is read-only",
		},
	);
	assert.equal(
		helpers.resolvePhotonVersionedStateActionGuard({
			capability: true,
			command: {
				id: "restore",
				kind: "restore",
				label: "Restore",
			},
		}).allowed,
		true,
	);
});

test("structured diff and conflict mapping provide safe fallbacks", async () => {
	const diff = await importSource<
		typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/versioned-state/diff.ts")
	>("pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/diff.ts");

	assert.deepEqual(
		diff.createPhotonStructuredDiff({ title: "A" }, { title: "B" }),
		[{ path: "title", kind: "changed", before: "A", after: "B" }],
	);

	const conflict = diff.mapPhotonSaveErrorToConflict({
		response: {
			status: 409,
			data: {
				code: "photon_concurrency_conflict",
				message: "stale",
				aggregateType: "document",
				aggregateId: "doc-1",
				expectedAggregateVersion: 1,
				actualAggregateVersion: 2,
				currentDocument: { title: "Server" },
			},
		},
	});

	assert.equal(conflict?.kind, "concurrency");
	assert.equal(conflict?.actualAggregateVersion, 2);
	assert.deepEqual(conflict?.theirs, { title: "Server" });
});

test("document and publication modules expose module-specific visual diff renderers", () => {
	const documentModule = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/document-module.ts",
	);
	const documentDiff = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/document-diff.tsx",
	);
	const publicationDiff = readSource(
		"pkg/npm/publication-foundation/publication-photon/src/versioned-state.tsx",
	);

	assert.match(documentModule, /diff: PhotonDocumentDiff/);
	assert.match(documentDiff, /photon-document-versioned-state-diff/);
	assert.match(documentDiff, /Page name/);
	assert.match(publicationDiff, /publication-versioned-state-diff/);
	assert.match(publicationDiff, /localizedLabel/);
	assert.doesNotMatch(publicationDiff, /<pre/);
});

test("document module reaches publication lifecycle parity (caps + commands + labels)", () => {
	const documentModule = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/document-module.ts",
	);

	// Lifecycle capabilities are enabled — parity with posts (Publication).
	for (const cap of [
		"serverDraft: true",
		"publish: true",
		"release: true",
		"staleDraft: true",
	]) {
		assert.ok(documentModule.includes(cap), `document module must set ${cap}`);
	}

	// Lifecycle command descriptors with aggregate-scoped page-studio endpoints.
	for (const kind of [
		'kind: "save-draft"',
		'kind: "publish"',
		'kind: "discard-draft"',
		'kind: "resolve-conflict"',
	]) {
		assert.ok(
			documentModule.includes(kind),
			`document module must declare ${kind}`,
		);
	}
	for (const endpoint of [
		"/page-studio/v1/pages/{aggregateId}/draft",
		"/page-studio/v1/pages/{aggregateId}/publish",
		"/page-studio/v1/pages/{aggregateId}/conflict/resolve",
	]) {
		assert.ok(
			documentModule.includes(endpoint),
			`document module must target ${endpoint}`,
		);
	}

	// Every page lifecycle + shared release event class is labelled (no unlabelled
	// history rows; FQNs must match the backend event classes).
	for (const event of [
		"DocumentDraftSaved",
		"DocumentPublished",
		"DocumentDraftDiscarded",
		"DocumentLivePromoted",
		"DocumentStateRestored",
		"DraftMarkedStale",
		"DraftRebased",
		"DraftConflictResolved",
	]) {
		assert.ok(
			documentModule.includes(event),
			`document module must label ${event}`,
		);
	}
});

test("document add-to-release stages into a selected release (command + gated payload)", () => {
	const documentModule = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/document-module.ts",
	);
	const studioPanel = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/studio-panel.tsx",
	);
	const stateHelpers = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/state-helpers.ts",
	);

	// (a) The command is declared and reuses the draft endpoint — the backend
	// stages release-scoped when the request carries a releaseId.
	assert.ok(
		documentModule.includes('kind: "add-to-release"'),
		"document module must declare the add-to-release command",
	);
	assert.match(
		documentModule,
		/addToRelease:[\s\S]*?endpoint: "\/page-studio\/v1\/pages\/\{aggregateId\}\/draft"/,
	);

	// (b) Add-to-release is gated on a SELECTED release (without one the backend
	// would record a plain local draft with no releaseId) and sends { releaseId }.
	assert.ok(
		studioPanel.includes("selectedReleaseId"),
		"studio panel must track a selected release",
	);
	assert.match(studioPanel, /addToReleaseCommand && selectedReleaseId/);
	assert.match(studioPanel, /\{ releaseId: selectedReleaseId \}/);
	assert.match(studioPanel, /onSelectRelease=\{\(release\) => setSelectedReleaseId/);

	// (c) The shared command executor forwards an optional payload to the transport.
	assert.match(stateHelpers, /payload\?: Record<string, unknown>/);
	assert.match(stateHelpers, /\.\.\.\(payload \? \{ payload \} : \{\}\)/);

	// (d) The transport FLATTENS payload into the request body so the backend reads
	// releaseId at the top level (it travels nested via `payload`, like endpoint
	// params). Without this the staging request would silently drop releaseId.
	const transport = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/transport.ts",
	);
	assert.match(transport, /const \{ payload, \.\.\.rest \} = input;/);
	assert.match(transport, /\{ \.\.\.rest, \.\.\.objectData\(payload\) \}/);
});

test("transport actually delivers add-to-release releaseId at the POST body top level (behavioural)", async () => {
	const { createLaravelPhotonVersionedStateTransport } = await importSource<{
		createLaravelPhotonVersionedStateTransport: (api: unknown) => {
			executeCommand: (input: unknown) => Promise<unknown>;
		};
	}>("pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/transport.ts");

	let captured: { url: string; data: Record<string, unknown> } | null = null;
	const fakeApi = {
		get: async () => ({ data: {} }),
		post: async (url: string, data: Record<string, unknown>) => {
			captured = { url, data };
			return {
				data: { ok: true, aggregateType: "document", aggregateId: "page-1" },
			};
		},
		put: async () => ({ data: { ok: true } }),
		delete: async () => ({ data: { ok: true } }),
	};

	const transport = createLaravelPhotonVersionedStateTransport(fakeApi);
	await transport.executeCommand({
		aggregateType: "document",
		aggregateId: "page-1",
		command: "photon.document.addToRelease",
		endpoint: "/page-studio/v1/pages/{aggregateId}/draft",
		method: "POST",
		payload: { releaseId: "rel-9" },
	});

	assert.ok(captured, "transport should POST a command request");
	assert.equal(captured.url, "/page-studio/v1/pages/page-1/draft");
	// The crux: releaseId must be TOP-LEVEL (where the page-studio endpoint reads
	// it), not buried under `payload` — else staging silently records a local draft.
	assert.equal(captured.data.releaseId, "rel-9");
});

test("transport exposes release lifecycle actions hitting the management endpoints (behavioural)", async () => {
	const { createLaravelPhotonVersionedStateTransport } = await importSource<{
		createLaravelPhotonVersionedStateTransport: (api: unknown) => {
			createRelease: (i: unknown) => Promise<unknown>;
			publishRelease: (id: string) => Promise<unknown>;
			cancelRelease: (id: string, i?: unknown) => Promise<unknown>;
			scheduleRelease: (id: string, i: unknown) => Promise<unknown>;
			removeFromRelease: (
				id: string,
				type: string,
				aggregateId: string,
			) => Promise<unknown>;
		};
	}>("pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/transport.ts");

	const calls: { url: string; data: Record<string, unknown> }[] = [];
	const fakeApi = {
		get: async () => ({ data: {} }),
		post: async (url: string, data: Record<string, unknown>) => {
			calls.push({ url, data });
			return { data: { ok: true } };
		},
		put: async () => ({ data: { ok: true } }),
		delete: async (url: string, opts?: { data?: Record<string, unknown> }) => {
			calls.push({ url, data: opts?.data ?? {} });
			return { data: { ok: true } };
		},
	};
	const transport = createLaravelPhotonVersionedStateTransport(fakeApi);

	await transport.createRelease({ name: "Spring drop" });
	await transport.publishRelease("rel-1");
	await transport.cancelRelease("rel-1", { reason: "stop" });
	await transport.scheduleRelease("rel-1", {
		scheduledFor: "2030-01-01T00:00:00.000Z",
	});
	await transport.removeFromRelease("rel-1", "document", "doc-7");

	assert.equal(calls.length, 5);
	assert.match(calls[0].url, /versioned-state\/releases$/);
	assert.equal(calls[0].data.name, "Spring drop");
	assert.match(calls[1].url, /versioned-state\/releases\/rel-1\/publish$/);
	assert.match(calls[2].url, /versioned-state\/releases\/rel-1\/cancel$/);
	assert.equal(calls[2].data.reason, "stop");
	assert.match(calls[3].url, /versioned-state\/releases\/rel-1\/schedule$/);
	assert.equal(calls[3].data.scheduledFor, "2030-01-01T00:00:00.000Z");
	// remove-from-release goes through DELETE on the nested contents path.
	assert.match(
		calls[4].url,
		/versioned-state\/releases\/rel-1\/contents\/document\/doc-7$/,
	);
});

test("release composer wires create/publish/cancel lifecycle actions", () => {
	const studioPanel = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/studio-panel.tsx",
	);
	const surfaces = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/surfaces.tsx",
	);

	for (const wiring of [
		"transport.createRelease",
		"transport.publishRelease",
		"transport.cancelRelease",
		"transport.scheduleRelease",
		"transport.removeFromRelease",
		"onCreateRelease={!readonly ? createRelease",
		"onPublishRelease={!readonly ? publishRelease",
		"onCancelRelease={!readonly ? cancelRelease",
		"onScheduleRelease={!readonly ? scheduleRelease",
		"onRemoveContent={!readonly ? removeReleaseContent",
	]) {
		assert.ok(
			studioPanel.includes(wiring),
			`studio panel must wire ${wiring}`,
		);
	}
	// The panel surfaces a create input + per-release publish/cancel affordances +
	// a per-content Remove action.
	for (const affordance of [
		"onCreateRelease",
		"onPublishRelease",
		"onCancelRelease",
		"onRemoveContent",
		"New release name",
	]) {
		assert.ok(
			surfaces.includes(affordance),
			`release panel must render ${affordance}`,
		);
	}
});

test("transport.releaseContents fetches a release's staged aggregates (behavioural)", async () => {
	const { createLaravelPhotonVersionedStateTransport } = await importSource<{
		createLaravelPhotonVersionedStateTransport: (api: unknown) => {
			releaseContents: (id: string) => Promise<unknown[]>;
		};
	}>("pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/transport.ts");

	let capturedUrl: string | null = null;
	const fakeApi = {
		get: async (url: string) => {
			capturedUrl = url;
			return {
				data: {
					contents: [
						{
							releaseId: "rel-1",
							aggregateType: "document",
							aggregateId: "page-1",
							summary: { name: "Home", route: "/", status: "published" },
						},
					],
				},
			};
		},
		post: async () => ({ data: { ok: true } }),
		put: async () => ({ data: { ok: true } }),
		delete: async () => ({ data: { ok: true } }),
	};

	const transport = createLaravelPhotonVersionedStateTransport(fakeApi);
	const contents = await transport.releaseContents("rel-1");

	assert.match(
		capturedUrl ?? "",
		/versioned-state\/releases\/rel-1\/contents$/,
	);
	assert.equal(contents.length, 1);
	assert.equal(
		(contents[0] as { aggregateId: string }).aggregateId,
		"page-1",
	);
});

test("release composer shows the selected release's staged contents grouped by type", () => {
	const studioPanel = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/studio-panel.tsx",
	);
	const surfaces = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/surfaces.tsx",
	);

	// Studio panel loads contents for the selected release and feeds the panel
	// (whitespace-tolerant — the formatter may break the method chain).
	assert.match(
		studioPanel,
		/transport\s*\.releaseContents\(selectedReleaseId\)/,
	);
	assert.match(
		studioPanel,
		/contents=\{selectedReleaseId \? releaseContents : undefined\}/,
	);
	// Adding to release re-fetches the contents.
	assert.ok(studioPanel.includes("setContentsRefresh"));

	// The panel groups contents by aggregate type with human labels.
	for (const piece of [
		"groupReleaseContentsByType",
		"releaseTypeLabel",
		'photon-versioned-release-contents',
	]) {
		assert.ok(surfaces.includes(piece), `release panel must use ${piece}`);
	}

	// The Document Bar reflects whether THIS page is already staged in the active
	// release (so a re-add reads as a no-op "In release" rather than an action).
	assert.ok(studioPanel.includes("currentPageInSelectedRelease"));
	assert.match(
		studioPanel,
		/addedToRelease=\{currentPageInSelectedRelease\}/,
	);
	assert.ok(
		surfaces.includes('"In release"'),
		"document bar must label an already-staged page as In release",
	);

	// A staged content row can be previewed (its release-scoped payload vs live)
	// via a release-lens preview rendered in a compare view.
	assert.ok(studioPanel.includes("previewReleaseContent"));
	assert.ok(studioPanel.includes("releaseCurrentPayload"));
	assert.match(studioPanel, /lens:\s*"release"/);
	assert.ok(
		surfaces.includes("onPreviewContent"),
		"release panel must offer a per-content Preview action",
	);
	// A type without a materialized payload (e.g. profile, stored out-of-band)
	// shows an honest notice rather than a misleading diff against null.
	assert.match(studioPanel, /releasePreview\.result\.releasePayload == null/);
	assert.ok(
		studioPanel.includes("No staged payload preview is available"),
	);
});

test("profile-branch pages route draft/discard to the branch scope and hide Publish", () => {
	const studioPanel = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/studio-panel.tsx",
	);
	const surface = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-studio-surface.tsx",
	);

	// The surface threads metadataBaseline.scopeId into the panel.
	assert.match(
		surface,
		/scopeId=\{page\.metadataBaseline\?\.scopeId \?\? null\}/,
	);
	// The panel accepts scopeId and routes Save/Discard to the branch projection.
	assert.match(studioPanel, /scopeId\?: string \| null/);
	assert.match(studioPanel, /scopeId \? \{ scopeId \} : undefined/);
	// Publish is hidden for a scoped (profile-branch) page — branch publish is not
	// scope-correct yet, so it must not promote the wrong (live) payload.
	assert.ok(
		studioPanel.includes("!scopeId"),
		"canPublish must be gated off when scopeId is set",
	);
});

test("Studio command conflicts render the generic conflict dialog with module diff", () => {
	const studioPanel = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/studio-panel.tsx",
	);
	const surfaces = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/surfaces.tsx",
	);

	assert.match(studioPanel, /PhotonConflictDialog/);
	assert.match(studioPanel, /setConflict\(result\.conflict\)/);
	assert.match(studioPanel, /renderer={module\?\.diff}/);
	assert.doesNotMatch(studioPanel, /toast\.error\(result\.conflict\.message\)/);
	assert.match(surfaces, /photon-versioned-conflict-dialog/);
	assert.match(surfaces, /Keep local draft/);
});

test("Laravel transport parses history, stale draft, and command conflict payloads", async () => {
	const { createLaravelPhotonVersionedStateTransport } = await importSource<
		typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/versioned-state/transport.ts")
	>("pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/transport.ts");
	const calls: Array<{
		method: string;
		url: string;
		payload?: unknown;
		params?: unknown;
	}> = [];
	const api = {
		get: async (url: string, config?: { params?: unknown }) => {
			calls.push({ method: "GET", url, params: config?.params });

			if (url.endsWith("/history")) {
				return {
					data: {
						entries: [
							{
								id: "event-1",
								aggregateType: "document",
								aggregateId: "doc-1",
								aggregateVersion: 1,
								eventType: "Created",
							},
						],
						nextCursor: "10",
					},
				};
			}

			if (url.endsWith("/preview")) {
				return {
					data: {
						lens: "revision",
						readonly: true,
						aggregateType: "document",
						aggregateId: "doc-1",
						state: { name: "Revision" },
						baseState: { name: "Revision" },
						currentState: { name: "Current" },
					},
				};
			}

			return {
				data: {
					staleDraft: {
						mode: "merge_required",
						aggregateType: "publication",
						aggregateId: "pub-1",
						draftChangedPaths: ["title"],
						releasedChangedPaths: ["title"],
					},
				},
			};
		},
		post: async (url: string, payload?: unknown) => {
			calls.push({ method: "POST", url, payload });

			if (
				typeof payload === "object" &&
				payload !== null &&
				(payload as { command?: unknown }).command === "restore"
			) {
				throw {
					response: {
						status: 409,
						data: {
							ok: false,
							conflict: {
								kind: "concurrency",
								message: "restore conflict",
								aggregateType: "document",
								aggregateId: "doc-1",
								expectedAggregateVersion: 1,
								actualAggregateVersion: 2,
							},
						},
					},
				};
			}

			return {
				data: {
					ok: false,
					conflict: {
						kind: "concurrency",
						message: "stale",
					},
				},
			};
		},
		put: async () => ({ data: {} }),
		delete: async (url: string, config?: { data?: unknown }) => {
			calls.push({ method: "DELETE", url, payload: config?.data });

			return {
				data: {
					ok: true,
				},
			};
		},
	};
	const transport = createLaravelPhotonVersionedStateTransport(api);

	const history = await transport.history({
		aggregateType: "document",
		aggregateId: "doc-1",
		cursor: "20",
	});
	const preview = await transport.preview({
		aggregateType: "document",
		aggregateId: "doc-1",
		lens: "revision",
		revisionId: "event-1",
	});
	const staleDraft = await transport.staleDraft({
		aggregateType: "publication",
		aggregateId: "pub-1",
	});
	const result = await transport.executeCommand({
		aggregateType: "publication",
		aggregateId: "pub-1",
		command: "publish",
	});
	const discard = await transport.executeCommand({
		aggregateType: "publication",
		aggregateId: "pub-1",
		command: "publication.discardDraft",
		endpoint: "/publication-studio/v1/publications/{aggregateId}/draft",
		method: "DELETE",
	});
	const restoreConflict = await transport.restore({
		aggregateType: "document",
		aggregateId: "doc-1",
		command: "restore",
		revisionId: "event-1",
		expectedAggregateVersion: 1,
	});

	assert.equal(history.nextCursor, "10");
	assert.deepEqual(preview.currentState, { name: "Current" });
	assert.deepEqual(preview.baseState, { name: "Revision" });
	assert.equal(staleDraft?.mode, "merge_required");
	assert.equal(result.conflict?.message, "stale");
	assert.equal(discard.ok, true);
	assert.equal(restoreConflict.conflict?.message, "restore conflict");
	assert.equal(restoreConflict.conflict?.actualAggregateVersion, 2);
	assert.deepEqual(calls[0], {
		method: "GET",
		url: "/photon/v1/versioned-state/history",
		params: {
			aggregateType: "document",
			aggregateId: "doc-1",
			cursor: "20",
		},
	});
	assert.deepEqual(calls.at(-2), {
		method: "DELETE",
		url: "/publication-studio/v1/publications/pub-1/draft",
		payload: {
			aggregateType: "publication",
			aggregateId: "pub-1",
			command: "publication.discardDraft",
			endpoint: "/publication-studio/v1/publications/{aggregateId}/draft",
			method: "DELETE",
		},
	});
});

test("page Server-draft badge reflects the resolved metadataBaseline, not just the capability", () => {
	const surface = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-studio-surface.tsx",
	);
	const panel = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/versioned-state/studio-panel.tsx",
	);

	// The studio surface threads the real "a server draft currently exists" state
	// from the resolved metadataBaseline into the panel.
	assert.match(
		surface,
		/serverDraftPresent=\{page\.metadataBaseline\?\.hasServerDraft \?\? null\}/,
	);

	// The panel drives the Document Bar "Server draft" badge from that real state
	// (falling back to the capability only when no baseline is reported), so the
	// badge no longer always shows just because the type supports server drafts.
	assert.match(panel, /serverDraftPresent\?: boolean \| null/);
	assert.match(
		panel,
		/serverDraftPresent \?\? capabilities\.serverDraft === true/,
	);
});
