import { z } from "zod";

const recordSchema = z.record(z.string(), z.unknown());

export const photonVersionedStateHistoryEntrySchema = z.object({
	id: z.string(),
	aggregateType: z.string(),
	aggregateId: z.string(),
	aggregateVersion: z.number().int().nonnegative(),
	eventType: z.string(),
	label: z.string().nullable().optional(),
	recordedAt: z.string().nullable().optional(),
	actorLabel: z.string().nullable().optional(),
	releaseId: z.string().nullable().optional(),
	operationId: z.string().nullable().optional(),
	isLegacyImported: z.boolean().optional(),
	isCorrection: z.boolean().optional(),
	isRestore: z.boolean().optional(),
	summary: recordSchema.optional(),
	payload: z.unknown().optional(),
});

export const photonVersionedStateHistoryPageSchema = z.object({
	entries: z.array(photonVersionedStateHistoryEntrySchema),
	nextCursor: z.string().nullable().optional(),
});

export const photonVersionedStatePreviewResultSchema = z.object({
	lens: z.enum(["revision", "release", "time"]),
	readonly: z.literal(true),
	aggregateType: z.string(),
	aggregateId: z.string(),
	state: z.unknown(),
	baseState: z.unknown().optional(),
	releasePayload: z.unknown().optional(),
	currentState: z.unknown().optional(),
	historyEntry: photonVersionedStateHistoryEntrySchema.nullable().optional(),
});

export const photonVersionedStateConflictSchema = z.object({
	kind: z.literal("concurrency"),
	message: z.string(),
	aggregateType: z.string().nullable().optional(),
	aggregateId: z.string().nullable().optional(),
	expectedAggregateVersion: z
		.number()
		.int()
		.nonnegative()
		.nullable()
		.optional(),
	actualAggregateVersion: z.number().int().nonnegative().nullable().optional(),
	base: z.unknown().optional(),
	mine: z.unknown().optional(),
	theirs: z.unknown().optional(),
});

export const photonVersionedStateStaleDraftSchema = z.object({
	mode: z.enum([
		"ignored",
		"auto_rebase",
		"merge_required",
		"manual_rebase_required",
	]),
	aggregateType: z.string(),
	aggregateId: z.string(),
	releaseId: z.string().nullable().optional(),
	draftChangedPaths: z.array(z.string()),
	releasedChangedPaths: z.array(z.string()),
	strictMode: z.boolean().optional(),
	surface: z
		.object({
			base: z.unknown(),
			current: z.unknown(),
			draft: z.unknown(),
		})
		.optional(),
});

export const photonVersionedStateCommandResultSchema = z.object({
	ok: z.boolean(),
	aggregateType: z.string().optional(),
	aggregateId: z.string().optional(),
	aggregateVersion: z.number().int().nonnegative().nullable().optional(),
	lastRecordedEventId: z.string().nullable().optional(),
	operationId: z.string().nullable().optional(),
	metadataBaseline: z.unknown().optional(),
	collaboration: z.unknown().optional(),
	conflict: photonVersionedStateConflictSchema.nullable().optional(),
	staleDraft: photonVersionedStateStaleDraftSchema.nullable().optional(),
});

export const photonVersionedStateReleaseSummarySchema = z.object({
	id: z.string(),
	name: z.string(),
	status: z.string(),
	aggregateVersion: z.number().int().nonnegative().nullable().optional(),
	scheduledFor: z.string().nullable().optional(),
	publishedAt: z.string().nullable().optional(),
	contentsCount: z.number().int().nonnegative().optional(),
});

export const photonVersionedStateReleaseContentSchema = z.object({
	releaseId: z.string(),
	aggregateType: z.string(),
	aggregateId: z.string(),
	summary: recordSchema.optional(),
});

export const photonVersionedStateOperationSummarySchema = z.object({
	id: z.string(),
	kind: z.string(),
	status: z.string(),
	label: z.string().nullable().optional(),
	startedAt: z.string().nullable().optional(),
	updatedAt: z.string().nullable().optional(),
	progress: recordSchema.optional(),
	reversible: z.boolean().optional(),
});
