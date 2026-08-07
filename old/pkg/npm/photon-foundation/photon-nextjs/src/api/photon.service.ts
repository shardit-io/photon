import type {
	PhotonDocument,
	PhotonDocumentBodySnapshot,
	PhotonMediaUploadInput,
	PhotonPageSettings,
	PhotonResources,
	PhotonSite,
	PhotonWorkspaceCapabilities,
	PhotonWorkspaceDescriptor,
} from "@init/photon";
import {
	resolvePhotonRequestHeaders,
	resolvePhotonWorkspaceParams,
} from "@init/photon/sdk";
import {
	normalizePhotonWorkspaceCapabilities,
	normalizePhotonWorkspaceDescriptor,
} from "@init/photon/shared";
import {
	createPhotonPageResponseSchema,
	listPhotonPagesResponseSchema,
	resolvePhotonPageResponseSchema,
	savePhotonDocumentResponseSchema,
	savePhotonPageResponseSchema,
	searchPhotonResponseSchema,
	showPhotonDocumentResponseSchema,
	storePhotonTemporaryUploadResponseSchema,
} from "./schemas/photon.schema";
import type { PhotonWorkspaceSelection } from "./photon-workspace.models";

export type PhotonApiTransportResponse<Data = unknown> = {
	data: Data;
};

export type PhotonApiTransport = {
	get: (
		url: string,
		config?: {
			params?: unknown;
			headers?: Record<string, string>;
		},
	) => Promise<PhotonApiTransportResponse>;
	post: (
		url: string,
		data?: unknown,
		config?: {
			params?: unknown;
			headers?: Record<string, string>;
		},
	) => Promise<PhotonApiTransportResponse>;
	put: (
		url: string,
		data?: unknown,
		config?: {
			params?: unknown;
			headers?: Record<string, string>;
		},
	) => Promise<PhotonApiTransportResponse>;
	patch?: (
		url: string,
		data?: unknown,
		config?: {
			params?: unknown;
			headers?: Record<string, string>;
		},
	) => Promise<PhotonApiTransportResponse>;
	delete?: (
		url: string,
		config?: {
			params?: unknown;
			headers?: Record<string, string>;
			data?: unknown;
		},
	) => Promise<PhotonApiTransportResponse>;
};

export type PhotonRequestLocaleSetter = (locale: string) => void;

export type PhotonRequestOptions = {
	locale?: string;
	workspace?: Partial<PhotonWorkspaceSelection> | null;
	/**
	 * A2 whole-site preview lens — when set (from `?photonRelease=<id>`), the page
	 * resolve requests that release's STAGED content. The backend HARD-GATES this on
	 * manage-auth and ignores it for unauthorized viewers, so threading it here can
	 * never leak unpublished content; an anonymous request simply gets live content.
	 */
	releaseId?: string | null;
};

const normalizeWorkspaceDescriptor = (
	input: unknown,
): null | PhotonWorkspaceDescriptor => {
	if (typeof input !== "object" || input === null) {
		return null;
	}

	const candidate = input as {
		profileId?: unknown;
		branch?: unknown;
		revisionId?: unknown;
		readonly?: unknown;
		headRevisionId?: unknown;
		profileName?: unknown;
		branchLabel?: unknown;
		revisionLabel?: unknown;
		readonlyReason?: unknown;
	};

	if (
		typeof candidate.profileId !== "string" ||
		typeof candidate.branch !== "string"
	) {
		return null;
	}

	return normalizePhotonWorkspaceDescriptor({
		ref: {
			profileId: candidate.profileId,
			branch: candidate.branch,
			revisionId:
				typeof candidate.revisionId === "string"
					? candidate.revisionId
					: undefined,
			readonly: Boolean(candidate.readonly),
		},
		headRevisionId:
			typeof candidate.headRevisionId === "string"
				? candidate.headRevisionId
				: null,
		profileName:
			typeof candidate.profileName === "string" ? candidate.profileName : null,
		branchLabel:
			typeof candidate.branchLabel === "string" ? candidate.branchLabel : null,
		revisionLabel:
			typeof candidate.revisionLabel === "string"
				? candidate.revisionLabel
				: null,
		readonlyReason:
			typeof candidate.readonlyReason === "string"
				? (candidate.readonlyReason as
						| "branch-lock"
						| "permission"
						| "policy"
						| "revision"
						| "unknown")
				: null,
	});
};

const normalizeWorkspaceCapabilities = (
	input: unknown,
): null | PhotonWorkspaceCapabilities => {
	if (typeof input !== "object" || input === null) {
		return null;
	}

	return normalizePhotonWorkspaceCapabilities(
		input as Partial<PhotonWorkspaceCapabilities>,
	);
};

export type PhotonResolvedPageView = ReturnType<
	typeof resolvePhotonPageResponseSchema.parse
> & {
	workspace: null | PhotonWorkspaceDescriptor;
	capabilities: null | PhotonWorkspaceCapabilities;
	revision: unknown;
};

export type PhotonPageService = ReturnType<
	typeof createPhotonPageService
>;

type PhotonPageServiceConfig = {
	apiOrigin?: string;
	photonPrefix?: string;
	uploadsPrefix?: string;
};

const trimTrailingSlashes = (value: string) => value.replace(/\/+$/, "");
const trimLeadingSlashes = (value: string) => value.replace(/^\/+/, "");

const resolveBackendEndpoint = (
	endpoint: string | undefined,
	config?: PhotonPageServiceConfig,
) => {
	if (!endpoint || /^https?:\/\//i.test(endpoint)) {
		return endpoint;
	}

	const origin = config?.apiOrigin ? trimTrailingSlashes(config.apiOrigin) : "";

	return origin === ""
		? endpoint
		: `${origin}/${trimLeadingSlashes(endpoint)}`;
};

const normalizeCollaborationEndpoint = <
	Payload extends { collaboration?: { presenceEndpoint?: string } | null },
>(
	payload: Payload,
	config?: PhotonPageServiceConfig,
): Payload => {
	if (!payload.collaboration?.presenceEndpoint) {
		return payload;
	}

	return {
		...payload,
		collaboration: {
			...payload.collaboration,
			presenceEndpoint: resolveBackendEndpoint(
				payload.collaboration.presenceEndpoint,
				config,
			),
		},
	};
};

export const createPhotonPageService = (
	transport: PhotonApiTransport,
	config?: PhotonPageServiceConfig,
) => ({
	async listPages(options?: PhotonRequestOptions) {
		const response = await transport.get(
			`${config?.photonPrefix ?? "/photon/v1"}/pages`,
			{
			params: resolvePhotonWorkspaceParams(options?.workspace),
			headers: resolvePhotonRequestHeaders(options),
			},
		);

		const parsed = listPhotonPagesResponseSchema.parse(response.data);

		return {
			...parsed,
			workspace: normalizeWorkspaceDescriptor(
				(response.data as { workspace?: unknown }).workspace,
			),
			capabilities: normalizeWorkspaceCapabilities(
				(response.data as { capabilities?: unknown }).capabilities,
			),
		};
	},
	async resolvePage(path: string, options?: PhotonRequestOptions) {
		const response = await transport.get(
			`${config?.photonPrefix ?? "/photon/v1"}/pages/resolve`,
			{
			params: {
				path,
				...resolvePhotonWorkspaceParams(options?.workspace),
				// A2 preview lens — backend-gated on manage-auth (no leakage risk).
				...(options?.releaseId ? { releaseId: options.releaseId } : {}),
			},
			headers: resolvePhotonRequestHeaders(options),
			},
		);

		const parsed = normalizeCollaborationEndpoint(
			resolvePhotonPageResponseSchema.parse(response.data),
			config,
		);

		return {
			...parsed,
			workspace: normalizeWorkspaceDescriptor(
				(response.data as { workspace?: unknown }).workspace,
			),
			capabilities: normalizeWorkspaceCapabilities(
				(response.data as { capabilities?: unknown }).capabilities,
			),
			revision: (response.data as { revision?: unknown }).revision ?? null,
		} satisfies PhotonResolvedPageView;
	},
	async show(documentKey: string, options?: PhotonRequestOptions) {
		const response = await transport.get(
			`${config?.photonPrefix ?? "/photon/v1"}/documents/${documentKey}`,
			{
				headers: resolvePhotonRequestHeaders(options),
			},
		);
		return showPhotonDocumentResponseSchema.parse(response.data);
	},
	async search(
		query: string,
		limit = 8,
		options?: PhotonRequestOptions,
	) {
		const response = await transport.get(
			`${config?.photonPrefix ?? "/photon/v1"}/search`,
			{
			params: {
				query,
				limit,
				...resolvePhotonWorkspaceParams(options?.workspace),
			},
			headers: resolvePhotonRequestHeaders(options),
			},
		);

		const parsed = searchPhotonResponseSchema.parse(response.data);

		return {
			...parsed,
			workspace: normalizeWorkspaceDescriptor(
				(response.data as { workspace?: unknown }).workspace,
			),
			capabilities: normalizeWorkspaceCapabilities(
				(response.data as { capabilities?: unknown }).capabilities,
			),
		};
	},
	async save(
		documentKey: string,
		document: PhotonDocument,
		options?: PhotonRequestOptions,
	) {
		const response = await transport.put(
			`${config?.photonPrefix ?? "/photon/v1"}/documents/${documentKey}`,
			{
				document,
			},
			{
				headers: resolvePhotonRequestHeaders(options),
			},
		);

		return savePhotonDocumentResponseSchema.parse(response.data);
	},
	async presence(
		endpoint: string,
		payload: unknown,
		options?: PhotonRequestOptions,
	) {
		const response = await transport.post(endpoint, payload, {
			headers: resolvePhotonRequestHeaders(options),
		});

		return response.data as
			| {
					participants?: unknown;
			  }
			| null;
	},
	async savePage(
		input: {
			pageKey: string;
			path: string;
			document: PhotonDocument;
			resources: PhotonResources;
			pageSettings: PhotonPageSettings;
			site: PhotonSite;
			workspace: PhotonWorkspaceSelection;
			expectedHeadRevisionId: string;
			expectedAggregateVersion?: number | null;
			bodySnapshot?: PhotonDocumentBodySnapshot;
			commitMessage?: string;
			saveMode?: "autosave" | "manual";
		},
		options?: PhotonRequestOptions,
	) {
		const response = await transport.put(
			`${config?.photonPrefix ?? "/photon/v1"}/pages/${encodeURIComponent(input.pageKey)}`,
			{
				path: input.path,
				document: input.document,
				resources: input.resources,
				pageSettings: input.pageSettings,
				site: input.site,
				workspace: resolvePhotonWorkspaceParams(input.workspace)
					.workspace,
				...(typeof input.expectedAggregateVersion === "number"
					? {
							expectedAggregateVersion: input.expectedAggregateVersion,
						}
					: {}),
				...(input.bodySnapshot ? { bodySnapshot: input.bodySnapshot } : {}),
				expectedHeadRevisionId: input.expectedHeadRevisionId,
				...(input.commitMessage ? { commitMessage: input.commitMessage } : {}),
				...(input.saveMode ? { saveMode: input.saveMode } : {}),
			},
			{
				headers: resolvePhotonRequestHeaders(options),
			},
		);

		const parsed = normalizeCollaborationEndpoint(
			savePhotonPageResponseSchema.parse(response.data),
			config,
		);

		return {
			...parsed,
			workspace: normalizeWorkspaceDescriptor(
				(response.data as { workspace?: unknown }).workspace,
			),
			capabilities: normalizeWorkspaceCapabilities(
				(response.data as { capabilities?: unknown }).capabilities,
			),
			revision: (response.data as { revision?: unknown }).revision ?? null,
		};
	},
	async createPage(
		input: {
			name: string;
			route: string;
			document?: PhotonDocument;
			pageSettings?: PhotonPageSettings;
			site?: PhotonSite;
			workspace: PhotonWorkspaceSelection;
			expectedHeadRevisionId: string;
			bodySnapshot?: PhotonDocumentBodySnapshot;
			commitMessage?: string;
			saveMode?: "autosave" | "manual";
		},
		options?: PhotonRequestOptions,
	) {
		const response = await transport.post(
			`${config?.photonPrefix ?? "/photon/v1"}/pages`,
			{
				name: input.name,
				route: input.route,
				document: input.document,
				pageSettings: input.pageSettings,
				site: input.site,
				workspace: resolvePhotonWorkspaceParams(input.workspace)
					.workspace,
				...(input.bodySnapshot ? { bodySnapshot: input.bodySnapshot } : {}),
				expectedHeadRevisionId: input.expectedHeadRevisionId,
				...(input.commitMessage ? { commitMessage: input.commitMessage } : {}),
				...(input.saveMode ? { saveMode: input.saveMode } : {}),
			},
			{
				headers: resolvePhotonRequestHeaders(options),
			},
		);

		const parsed = normalizeCollaborationEndpoint(
			createPhotonPageResponseSchema.parse(response.data),
			config,
		);

		return {
			...parsed,
			workspace: normalizeWorkspaceDescriptor(
				(response.data as { workspace?: unknown }).workspace,
			),
			capabilities: normalizeWorkspaceCapabilities(
				(response.data as { capabilities?: unknown }).capabilities,
			),
			revision: (response.data as { revision?: unknown }).revision ?? null,
		};
	},
	async uploadTemporaryMedia(
		input: PhotonMediaUploadInput,
		options?: PhotonRequestOptions,
	) {
		const formData = new FormData();
		formData.append("file", input.file);
		formData.append("context", "photon");
		formData.append("metadata[documentId]", input.documentId);
		formData.append("metadata[blockId]", input.blockId);
		formData.append("metadata[path]", input.path);

		const response = await transport.post(
			`${config?.uploadsPrefix ?? "/temporary-uploads/v1"}/uploads`,
			formData,
			{
				headers: {
					"Content-Type": "multipart/form-data",
					...resolvePhotonRequestHeaders(options),
				},
			},
		);

		const parsed = storePhotonTemporaryUploadResponseSchema.parse(
			response.data,
		);

		return {
			kind: "media" as const,
			url: parsed.upload.url,
			previewUrl: parsed.upload.previewUrl,
			temporaryUploadId: parsed.upload.id,
			name: parsed.upload.name,
			fileName: parsed.upload.fileName,
			mimeType: parsed.upload.mimeType,
			size: parsed.upload.size,
			extension: parsed.upload.extension ?? null,
			width: parsed.upload.width ?? null,
			height: parsed.upload.height ?? null,
			context: parsed.upload.context ?? null,
			expiresAt: parsed.upload.expiresAt ?? null,
			uploadedAt: parsed.upload.uploadedAt ?? null,
		};
	},
});
