import type {
	PhotonArea,
	PhotonBlock,
	PhotonStudioCollaborationConfig,
	PhotonStudioMetadataBaseline,
	PhotonDocument,
	PhotonFieldBinding,
	PhotonMediaValue,
	PhotonPageCatalogItem,
	PhotonPageRuntimeData,
	PhotonPageSettings,
	PhotonResources,
	PhotonSearchResult,
	PhotonSite,
	PhotonSiteRegion,
	PhotonSiteSettings,
} from "@init/photon";
import z from "zod";

const normalizeEmptyPhpArrayToRecord = (value: unknown) =>
	Array.isArray(value) && value.length === 0 ? {} : value;

const normalizePhotonSiteRegions = (value: unknown) => {
	if (Array.isArray(value)) {
		return Object.fromEntries(
			value.flatMap((candidate) =>
				typeof candidate === "object" &&
				candidate !== null &&
				typeof (candidate as { key?: unknown }).key === "string"
					? [[(candidate as { key: string }).key, candidate]]
					: [],
			),
		);
	}

	return normalizeEmptyPhpArrayToRecord(value);
};

const photonFieldBindingSchema: z.ZodType<PhotonFieldBinding> =
	z.object({
		source: z.string(),
		path: z.string(),
		mode: z.enum(["read", "write"]).optional(),
		adapter: z.string().optional(),
	});

const photonBindingsSchema = z.preprocess(
	normalizeEmptyPhpArrayToRecord,
	z.record(z.string(), photonFieldBindingSchema),
);

const photonBlockSchema: z.ZodType<PhotonBlock> = z.lazy(() =>
	z.object({
		id: z.string(),
		module: z.string(),
		type: z.string(),
		props: z.preprocess(
			normalizeEmptyPhpArrayToRecord,
			z.record(z.string(), z.unknown()),
		),
		bindings: photonBindingsSchema.optional(),
		areas: z.array(photonAreaSchema).optional(),
	}),
);

const photonAreaSchema: z.ZodType<PhotonArea> = z.lazy(() =>
	z.object({
		id: z.string(),
		label: z.string().optional(),
		blocks: z.array(photonBlockSchema),
	}),
);

export const photonDocumentSchema: z.ZodType<PhotonDocument> =
	z.object({
		id: z.string(),
		name: z.string(),
		route: z.string(),
		updatedAt: z.string(),
		blocks: z.array(photonBlockSchema),
	});

export const photonIntegrationSchema = z.object({
	module: z.string(),
	label: z.string(),
	blocks: z.array(
		z.object({
			type: z.string(),
			label: z.string(),
			category: z.string(),
			description: z.string(),
		}),
	),
});

export const photonResourcesSchema: z.ZodType<PhotonResources> =
	z.preprocess(
		normalizeEmptyPhpArrayToRecord,
		z.record(z.string(), z.unknown()),
	);

export const photonPageSettingsSchema: z.ZodType<PhotonPageSettings> =
	z.preprocess(
		normalizeEmptyPhpArrayToRecord,
		z.record(z.string(), z.unknown()),
	);

export const photonPageRuntimeDataSchema: z.ZodType<PhotonPageRuntimeData> =
	z.preprocess(
		normalizeEmptyPhpArrayToRecord,
		z.record(z.string(), z.unknown()),
	);

export const photonSiteSettingsSchema: z.ZodType<PhotonSiteSettings> =
	z.preprocess(
		normalizeEmptyPhpArrayToRecord,
		z.record(z.string(), z.unknown()),
	);

export const photonPageCatalogItemSchema: z.ZodType<PhotonPageCatalogItem> =
	z.object({
		key: z.string(),
		name: z.string(),
		description: z.string().nullable().optional(),
		group: z.string().nullable().optional(),
		kind: z.enum(["page", "template"]),
		route: z.string(),
		routePattern: z.string().nullable().optional(),
		navigationRoute: z.string().nullable().optional(),
		canOpen: z.boolean(),
		canDuplicate: z.boolean(),
		isDynamic: z.boolean(),
	});

export const photonSiteRegionSchema: z.ZodType<PhotonSiteRegion> =
	z.object({
		key: z.string(),
		label: z.string(),
		order: z.number(),
		lockedOnCanvas: z.boolean(),
		document: photonDocumentSchema,
	});

export const photonSiteSchema: z.ZodType<PhotonSite> = z.object(
	{
		settings: photonSiteSettingsSchema.default({}),
		regions: z.preprocess(
			normalizePhotonSiteRegions,
			z.record(z.string(), photonSiteRegionSchema),
		),
	},
);

export const photonStudioPresenceActorSchema: z.ZodType<
	NonNullable<PhotonStudioCollaborationConfig["presence"]>["self"]
> = z.object({
	id: z.string(),
	type: z.string(),
	label: z.string(),
	sessionId: z.string().optional(),
});

const photonStudioPresenceTargetSchema = z.object({
	kind: z.enum(["block", "field", "page", "site", "custom"]),
	label: z.string(),
	blockId: z.string().nullable().optional(),
	fieldPath: z.string().nullable().optional(),
	path: z.string().nullable().optional(),
});

export const photonStudioPresenceParticipantSchema: z.ZodType<
	PhotonStudioCollaborationConfig["presence"]["initialParticipants"][number]
> = z.object({
	sessionId: z.string(),
	actor: photonStudioPresenceActorSchema,
	editingTarget: z.string().nullable().optional(),
	target: photonStudioPresenceTargetSchema.nullable().optional(),
	cursor: z
		.object({
			target: photonStudioPresenceTargetSchema,
			updatedAt: z.string().nullable().optional(),
		})
		.nullable()
		.optional(),
	status: z.enum(["online", "offline"]).optional(),
	joinedAt: z.string().nullable().optional(),
	lastSeenAt: z.string().nullable().optional(),
});

export const photonStudioMetadataBaselineSchema: z.ZodType<PhotonStudioMetadataBaseline> =
	z.object({
		documentId: z.string(),
		expectedAggregateVersion: z.number(),
		expectedHeadRevisionId: z.string().nullable(),
		lastRecordedEventId: z.string().nullable().optional(),
		scopeId: z.string().nullable().optional(),
		hasServerDraft: z.boolean().optional(),
		writable: z.boolean().optional(),
		draftBody: z.boolean().optional(),
	});

export const photonStudioCollaborationSchema: z.ZodType<PhotonStudioCollaborationConfig> =
	z.object({
		provider: z.object({
			kind: z.literal("broadcast-channel"),
			room: z.string(),
			token: z.string(),
			rejoinPolicy: z.literal("session-authoritative-lww"),
		}),
		body: z.object({
			documentId: z.string(),
			bodyAggregateId: z.string(),
			locale: z.string(),
			countedEventAggregate: z.literal("document_body"),
		}),
		presence: z.object({
			self: photonStudioPresenceActorSchema,
			initialParticipants: z
				.array(photonStudioPresenceParticipantSchema)
				.default([]),
			offlineAfterMs: z.number(),
			showEditingTarget: z.boolean(),
		}),
		presenceEndpoint: z.string().optional(),
	});

export const showPhotonDocumentResponseSchema = z.object({
	document: photonDocumentSchema,
	integrations: z.array(photonIntegrationSchema).default([]),
});

export const resolvePhotonPageResponseSchema = z.object({
	page: photonPageCatalogItemSchema,
	document: photonDocumentSchema,
	resources: photonResourcesSchema.default({}),
	pageSettings: photonPageSettingsSchema.default({}),
	runtimeData: photonPageRuntimeDataSchema.default({}),
	site: photonSiteSchema.default({ settings: {}, regions: {} }),
	pages: z.array(photonPageCatalogItemSchema).default([]),
	integrations: z.array(photonIntegrationSchema).default([]),
	metadataBaseline: photonStudioMetadataBaselineSchema.nullish(),
	collaboration: photonStudioCollaborationSchema.nullish(),
});

export const listPhotonPagesResponseSchema = z.object({
	pages: z.array(photonPageCatalogItemSchema).default([]),
	integrations: z.array(photonIntegrationSchema).default([]),
});

export const savePhotonDocumentResponseSchema = z.object({
	document: photonDocumentSchema,
});

export const savePhotonPageResponseSchema = z.object({
	page: photonPageCatalogItemSchema,
	document: photonDocumentSchema,
	resources: photonResourcesSchema.default({}),
	pageSettings: photonPageSettingsSchema.default({}),
	runtimeData: photonPageRuntimeDataSchema.default({}),
	site: photonSiteSchema.default({ settings: {}, regions: {} }),
	pages: z.array(photonPageCatalogItemSchema).default([]),
	metadataBaseline: photonStudioMetadataBaselineSchema.nullish(),
	collaboration: photonStudioCollaborationSchema.nullish(),
});

export const createPhotonPageResponseSchema =
	resolvePhotonPageResponseSchema;

export const photonMediaValueSchema: z.ZodType<PhotonMediaValue> =
	z.object({
		kind: z.literal("media"),
		url: z.string(),
		previewUrl: z.string().nullable().optional(),
		temporaryUploadId: z.string().nullable().optional(),
		mediaId: z.string().nullable().optional(),
		name: z.string().nullable().optional(),
		fileName: z.string().nullable().optional(),
		mimeType: z.string().nullable().optional(),
		size: z.number().nullable().optional(),
		extension: z.string().nullable().optional(),
		width: z.number().nullable().optional(),
		height: z.number().nullable().optional(),
		context: z.string().nullable().optional(),
		expiresAt: z.string().nullable().optional(),
		uploadedAt: z.string().nullable().optional(),
	});

export const storePhotonTemporaryUploadResponseSchema = z.object({
	upload: z.object({
		id: z.string(),
		kind: z.literal("temporary-upload"),
		url: z.string(),
		previewUrl: z.string().nullable().optional(),
		name: z.string(),
		fileName: z.string(),
		mimeType: z.string(),
		size: z.number(),
		extension: z.string().nullable().optional(),
		width: z.number().nullable().optional(),
		height: z.number().nullable().optional(),
		context: z.string().nullable().optional(),
		expiresAt: z.string().nullable().optional(),
		uploadedAt: z.string().nullable().optional(),
	}),
});

export const photonSearchResultSchema: z.ZodType<PhotonSearchResult> =
	z.object({
		id: z.string(),
		pageKey: z.string(),
		pageName: z.string(),
		pageGroup: z.string().nullable().optional(),
		pageKind: z.enum(["page", "template"]),
		route: z.string(),
		blockId: z.string(),
		path: z.string(),
		targetId: z.string(),
		occurrence: z.number().int().min(0),
		snippet: z.string(),
	});

export const searchPhotonResponseSchema = z.object({
	results: z.array(photonSearchResultSchema).default([]),
});

export type ShowPhotonDocumentResponse = z.infer<
	typeof showPhotonDocumentResponseSchema
>;

export type ResolvePhotonPageResponse = z.infer<
	typeof resolvePhotonPageResponseSchema
>;

export type ListPhotonPagesResponse = z.infer<
	typeof listPhotonPagesResponseSchema
>;

export type SearchPhotonResponse = z.infer<
	typeof searchPhotonResponseSchema
>;
