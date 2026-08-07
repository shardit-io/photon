import { getPhotonDocumentFingerprint } from "../../helpers/document";
import { clonePhotonValue, setValueAtPath } from "../../helpers/path";
import {
	canSavePhotonWorkspace,
	getPhotonWorkspaceIdentityKey,
	normalizePhotonWorkspaceCapabilities,
	normalizePhotonWorkspaceDescriptor,
} from "../../helpers/workspace";
import {
	createPhotonYDoc,
	preparePhotonDocumentBodySave,
} from "../crdt";
import type * as Y from "yjs";
import type {
	PhotonDocument,
	PhotonPageCatalogItem,
	PhotonPageSettings,
	PhotonResources,
	PhotonSite,
	PhotonWorkspaceCapabilities,
	PhotonWorkspaceDescriptor,
} from "../../types";
import type {
	PhotonStudioCollaborationConfig,
	PhotonDocumentBodySnapshot,
	PhotonStudioMetadataBaseline,
	PhotonStudioSavePayload,
	PhotonStudioSaveResult,
	PhotonStudioSaveReason,
	PhotonStudioSiteSettingChangeContext,
} from "../types";

export const DEFAULT_PHOTON_DOCUMENT_BODY_UPLOAD_URL =
	"/api/temporary-uploads/v1/uploads";

export type PersistedDraftEnvelope = {
	workspaceKey?: string | null;
	document?: Partial<PhotonDocument>;
	resources?: PhotonResources;
	pageSettings?: PhotonPageSettings;
	site?: PhotonSite;
};

export type ParsedPersistedDraft = {
	payload: PhotonStudioSavePayload;
	workspaceKey: string | null;
};

export const parseBooleanStorageValue = (rawValue: string) => {
	if (rawValue === "true") {
		return true;
	}

	if (rawValue === "false") {
		return false;
	}

	return null;
};

export const getDefaultPhotonAutosaveEnabled = () => false;

export const parsePersistedDraft = (
	rawValue: string,
	fallbackUpdatedAt: string,
): ParsedPersistedDraft | null => {
	try {
		const parsedValue = JSON.parse(rawValue) as
			| Partial<PhotonDocument>
			| PersistedDraftEnvelope;
		const parsedEnvelope =
			typeof parsedValue === "object" &&
			parsedValue !== null &&
			"document" in parsedValue
				? (parsedValue as PersistedDraftEnvelope)
				: null;
		const parsedDocument: null | Partial<PhotonDocument> =
			parsedEnvelope?.document ??
			(parsedValue as Partial<PhotonDocument>);

		if (
			typeof parsedDocument?.id !== "string" ||
			typeof parsedDocument?.name !== "string" ||
			typeof parsedDocument?.route !== "string" ||
			!Array.isArray(parsedDocument?.blocks)
		) {
			return null;
		}

		return {
			workspaceKey:
				typeof parsedEnvelope?.workspaceKey === "string"
					? parsedEnvelope.workspaceKey
					: null,
			payload: {
				expectedAggregateVersion: null,
				expectedHeadRevisionId: null,
				saveMode: "manual",
				document: clonePhotonValue({
					id: parsedDocument.id,
					name: parsedDocument.name,
					route: parsedDocument.route,
					updatedAt:
						typeof parsedDocument.updatedAt === "string"
							? parsedDocument.updatedAt
							: fallbackUpdatedAt,
					blocks: parsedDocument.blocks,
				}),
				resources: clonePhotonValue(parsedEnvelope?.resources ?? {}),
				pageSettings: clonePhotonValue(
					parsedEnvelope?.pageSettings ?? {},
				),
				site: clonePhotonValue(
					parsedEnvelope?.site ?? {
						settings: {},
						regions: {},
					},
				),
			},
		};
	} catch {
		return null;
	}
};

export const getPhotonStudioFingerprint = (
	document: PhotonDocument,
	resources: PhotonResources,
	pageSettings: PhotonPageSettings,
	site: PhotonSite,
	workspace?: PhotonWorkspaceDescriptor,
) =>
	JSON.stringify({
		workspace: getPhotonWorkspaceIdentityKey(workspace),
		document: getPhotonDocumentFingerprint(document),
		resources,
		pageSettings,
		site,
	});

export const normalizePhotonStudioWorkspace = (
	workspace?: PhotonWorkspaceDescriptor,
) => normalizePhotonWorkspaceDescriptor(workspace);

export const normalizePhotonStudioCapabilities = (
	capabilities?: Partial<PhotonWorkspaceCapabilities>,
) => normalizePhotonWorkspaceCapabilities(capabilities);

export const resolvePhotonStudioWorkspaceKey = (
	workspace?: PhotonWorkspaceDescriptor,
) => getPhotonWorkspaceIdentityKey(workspace);

export const resolvePhotonStudioDraftStorageKey = ({
	baseKey,
	workspace,
}: {
	baseKey: string;
	workspace?: PhotonWorkspaceDescriptor;
}) => `${baseKey}:${getPhotonWorkspaceIdentityKey(workspace)}`;

export const resolvePhotonStudioRecoveredDraft = ({
	storedDraft,
	workspace,
	workspaceKey,
	initialStateFingerprint,
	canSaveDocument,
	contentRevision,
}: {
	storedDraft: ParsedPersistedDraft | null;
	workspace?: PhotonWorkspaceDescriptor;
	workspaceKey: string;
	initialStateFingerprint: string;
	canSaveDocument: boolean;
	contentRevision: number;
}) => {
	if (!storedDraft) {
		return null;
	}

	if (
		storedDraft.workspaceKey !== null &&
		storedDraft.workspaceKey !== workspaceKey
	) {
		return null;
	}

	if (!canSaveDocument || contentRevision !== 0) {
		return null;
	}

	const recoveredFingerprint = getPhotonStudioFingerprint(
		storedDraft.payload.document,
		storedDraft.payload.resources,
		storedDraft.payload.pageSettings,
		storedDraft.payload.site,
		workspace,
	);

	if (recoveredFingerprint === initialStateFingerprint) {
		return null;
	}

	return storedDraft;
};

export const createPhotonStudioSavePayload = ({
	workspace,
	expectedAggregateVersion,
	expectedHeadRevisionId,
	saveMode,
	document,
	resources,
	pageSettings,
	site,
	bodySnapshot,
}: {
	workspace?: PhotonWorkspaceDescriptor;
	expectedAggregateVersion?: number | null;
	expectedHeadRevisionId?: string | null;
	saveMode: PhotonStudioSaveReason;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	bodySnapshot?: PhotonDocumentBodySnapshot;
}): PhotonStudioSavePayload => ({
	workspace,
	expectedAggregateVersion: expectedAggregateVersion ?? null,
	expectedHeadRevisionId:
		expectedHeadRevisionId ?? workspace?.headRevisionId ?? null,
	commitMessage: null,
	saveMode,
	document,
	resources,
	pageSettings,
	site,
	bodySnapshot,
});

export const preparePhotonStudioBodySnapshot = async ({
	document,
	ydoc,
	locale,
	uploadUrl = DEFAULT_PHOTON_DOCUMENT_BODY_UPLOAD_URL,
	uploadHeaders,
	fetchImpl,
}: {
	document: PhotonDocument;
	ydoc?: Y.Doc;
	locale: string;
	uploadUrl?: string;
	uploadHeaders?: HeadersInit;
	fetchImpl?: typeof fetch;
}): Promise<PhotonDocumentBodySnapshot | undefined> => {
	if (document.blocks.length === 0) {
		return undefined;
	}

	return preparePhotonDocumentBodySave({
		locale,
		ydoc: ydoc ?? createPhotonYDoc(document.blocks),
		uploadUrl,
		uploadHeaders,
		fetchImpl,
		metadata: {
			documentId: document.id,
		},
	});
};

export const createPhotonStudioSaveResult = ({
	workspace,
	metadataBaseline,
	collaboration,
	expectedHeadRevisionId,
	saveMode,
	document,
	resources,
	pageSettings,
	site,
	bodySnapshot,
}: {
	workspace?: PhotonWorkspaceDescriptor;
	metadataBaseline?: PhotonStudioMetadataBaseline | null;
	collaboration?: PhotonStudioCollaborationConfig | null;
	expectedHeadRevisionId?: string | null;
	saveMode: PhotonStudioSaveReason;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	bodySnapshot?: PhotonDocumentBodySnapshot;
}): PhotonStudioSaveResult => ({
	workspace,
	metadataBaseline,
	collaboration,
	expectedHeadRevisionId:
		expectedHeadRevisionId ?? workspace?.headRevisionId ?? null,
	commitMessage: null,
	saveMode,
	document,
	resources,
	pageSettings,
	site,
	bodySnapshot,
});

export const preparePhotonStudioSavePayload = async ({
	workspace,
	metadataBaseline,
	collaboration,
	expectedHeadRevisionId,
	persistBody = "if-dirty",
	bodyDirty = true,
	saveMode,
	document,
	resources,
	pageSettings,
	site,
	contentLocale,
	liveBodyDocument,
	uploadUrl,
	uploadHeaders,
	fetchImpl,
}: {
	workspace?: PhotonWorkspaceDescriptor;
	metadataBaseline?: PhotonStudioMetadataBaseline | null;
	collaboration?: PhotonStudioCollaborationConfig | null;
	expectedHeadRevisionId?: string | null;
	persistBody?: "if-dirty" | "always" | "skip";
	bodyDirty?: boolean;
	saveMode: PhotonStudioSaveReason;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	contentLocale: string;
	liveBodyDocument?: Y.Doc;
	uploadUrl?: string;
	uploadHeaders?: HeadersInit;
	fetchImpl?: typeof fetch;
}): Promise<PhotonStudioSavePayload> => {
	const shouldPersistBody =
		persistBody === "always" || (persistBody === "if-dirty" && bodyDirty);
	const bodySnapshot = shouldPersistBody
		? await preparePhotonStudioBodySnapshot({
				document,
				ydoc: liveBodyDocument,
				locale: collaboration?.body.locale ?? contentLocale,
				uploadUrl,
				uploadHeaders,
				fetchImpl,
			})
		: undefined;

	return createPhotonStudioSavePayload({
		workspace,
		expectedAggregateVersion:
			metadataBaseline?.expectedAggregateVersion ?? null,
		expectedHeadRevisionId,
		saveMode,
		document,
		resources,
		pageSettings,
		site,
		bodySnapshot,
	});
};

export const preparePhotonStudioCreatePageInput = async ({
	name,
	route,
	duplicateCurrent,
	document,
	contentLocale,
	uploadUrl,
	uploadHeaders,
	fetchImpl,
}: {
	name: string;
	route: string;
	duplicateCurrent: boolean;
	document: PhotonDocument;
	contentLocale: string;
	uploadUrl?: string;
	uploadHeaders?: HeadersInit;
	fetchImpl?: typeof fetch;
}): Promise<{
	name: string;
	route: string;
	duplicateCurrent: boolean;
	bodySnapshot?: PhotonDocumentBodySnapshot;
}> => {
	const bodySnapshot =
		duplicateCurrent && document.blocks.length > 0
			? await preparePhotonStudioBodySnapshot({
					document,
					locale: contentLocale,
					uploadUrl,
					uploadHeaders,
					fetchImpl,
				})
			: undefined;

	return {
		name,
		route,
		duplicateCurrent,
		...(bodySnapshot ? { bodySnapshot } : {}),
	};
};

export const createPhotonStudioSiteSettingChangeContext = ({
	path,
	value,
	workspace,
	metadataBaseline,
	expectedHeadRevisionId,
	document,
	resources,
	pageSettings,
	site,
	currentPage,
}: {
	path: string;
	value: unknown;
	workspace?: PhotonWorkspaceDescriptor;
	metadataBaseline?: PhotonStudioMetadataBaseline | null;
	expectedHeadRevisionId?: string | null;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	currentPage?: PhotonPageCatalogItem | null;
}): PhotonStudioSiteSettingChangeContext => {
	const nextSiteSettings = setValueAtPath(
		clonePhotonValue(site.settings) as Record<string, unknown>,
		path,
		value,
	);

	return {
		...createPhotonStudioSavePayload({
			workspace,
			expectedAggregateVersion:
				metadataBaseline?.expectedAggregateVersion ?? null,
			expectedHeadRevisionId,
			saveMode: "manual",
			document,
			resources,
			pageSettings,
			site: {
				...clonePhotonValue(site),
				settings: nextSiteSettings,
			},
		}),
		currentPage: currentPage ?? null,
	};
};

export const canSavePhotonStudioDocument = ({
	isAdmin,
	workspace,
	capabilities,
}: {
	isAdmin: boolean;
	workspace?: PhotonWorkspaceDescriptor;
	capabilities?: Partial<PhotonWorkspaceCapabilities>;
}) =>
	canSavePhotonWorkspace({
		isAdmin,
		workspace,
		capabilities,
	});
