"use client";

import type { PhotonVersionedStateDiffInput } from "@init/photon";
import {
	definePhotonVersionedStateModule,
	type PhotonVersionedStateModuleDefinition,
} from "@init/photon/sdk";

const endpoint = (path: string) => `/publication-studio/v1${path}`;

const readPath = (value: unknown, path: string): unknown =>
	path.split(".").reduce<unknown>((current, segment) => {
		if (current && typeof current === "object" && segment in current) {
			return (current as Record<string, unknown>)[segment];
		}

		return undefined;
	}, value);

const isRecord = (value: unknown): value is Record<string, unknown> =>
	typeof value === "object" && value !== null && !Array.isArray(value);

const stripRichText = (value: string) =>
	value
		.replace(/<[^>]*>/gu, " ")
		.replace(/\s+/gu, " ")
		.trim();

const valueText = (value: unknown): string => {
	if (value === undefined || value === null || value === "") {
		return "Not set";
	}

	if (typeof value === "string") {
		const text = stripRichText(value);

		return text === "" ? "Not set" : text;
	}

	if (typeof value === "number" || typeof value === "boolean") {
		return String(value);
	}

	return JSON.stringify(value, null, 2);
};

const truncate = (value: string, limit = 220) =>
	value.length > limit ? `${value.slice(0, limit - 1)}...` : value;

const localizedLabel = (locale: string, field: string) =>
	`${locale.toUpperCase()} ${field}`;

const localesFor = (base: unknown, compare: unknown) => {
	const translations = [
		readPath(base, "translations"),
		readPath(compare, "translations"),
	].filter(isRecord);
	const locales = new Set<string>();

	for (const value of translations) {
		for (const locale of Object.keys(value)) {
			locales.add(locale);
		}
	}

	if (locales.size === 0) {
		locales.add("en");
		locales.add("ru");
	}

	return [...locales].sort();
};

const publicationRows = (input: PhotonVersionedStateDiffInput) => {
	const rows = [
		{ label: "Publication status", path: "status" },
		{ label: "Slug", path: "slug" },
		{ label: "Published at", path: "published_at" },
		{ label: "Primary locale", path: "primary_locale" },
		{ label: "Meta", path: "meta" },
	];

	for (const locale of localesFor(input.base, input.compare)) {
		rows.push(
			{ label: localizedLabel(locale, "title"), path: `translations.${locale}.title` },
			{
				label: localizedLabel(locale, "excerpt"),
				path: `translations.${locale}.excerpt`,
			},
			{
				label: localizedLabel(locale, "content"),
				path: `translations.${locale}.content`,
			},
		);
	}

	return rows
		.map((row) => ({
			...row,
			before: valueText(readPath(input.base, row.path)),
			after: valueText(readPath(input.compare, row.path)),
		}))
		.filter((row) => row.before !== row.after);
};

const PublicationDiff = ({ input }: { input: PhotonVersionedStateDiffInput }) => {
	const rows = publicationRows(input);

	return (
		<div className="space-y-2" data-testid="publication-versioned-state-diff">
			{rows.length === 0 ? (
				<p className="rounded-xl bg-slate-50 p-3 text-sm text-slate-500">
					No publication field changes.
				</p>
			) : (
				rows.map((row) => (
					<div
						key={row.path}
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

export const publicationVersionedStateModule: PhotonVersionedStateModuleDefinition =
	definePhotonVersionedStateModule({
		aggregateType: "publication",
		phpAggregate: "Init\\Publication\\Aggregates\\Publication",
		label: "Publication",
		capabilities: {
			history: true,
			preview: true,
			restore: true,
			serverDraft: true,
			publish: true,
			conflict: true,
			staleDraft: true,
			release: true,
			operations: true,
			diff: true,
		},
		labels: {
			"publication.draft": { label: "Server draft" },
			"publication.published": { label: "Published" },
			"publication.release": { label: "Release draft" },
			"Init\\Publication\\Events\\PublicationDraftSaved": {
				label: "Draft saved",
			},
			"Init\\Publication\\Events\\PublicationPublished": {
				label: "Published",
				highlight: true,
			},
			"Init\\Publication\\Events\\PublicationDraftDiscarded": {
				label: "Draft discarded",
			},
			"Init\\Publication\\Events\\PublicationStateRestored": {
				label: "Revision restored",
				highlight: true,
			},
			"Init\\Photon\\VersionedState\\Releases\\Events\\DraftMarkedStale": {
				label: "Draft marked stale",
				badge: "Conflict",
			},
			"Init\\Photon\\VersionedState\\Releases\\Events\\DraftRebased": {
				label: "Draft rebased",
			},
			"Init\\Photon\\VersionedState\\Releases\\Events\\DraftConflictResolved": {
				label: "Draft conflict resolved",
				highlight: true,
			},
		},
		commands: {
			saveDraft: {
				id: "publication.saveDraft",
				kind: "save-draft",
				label: "Save draft",
				method: "POST",
				endpoint: endpoint("/publications/{aggregateId}/draft"),
			},
			publish: {
				id: "publication.publish",
				kind: "publish",
				label: "Publish",
				method: "POST",
				endpoint: endpoint("/publications/{aggregateId}/publish"),
				requiresConfirmation: true,
			},
			discardDraft: {
				id: "publication.discardDraft",
				kind: "discard-draft",
				label: "Discard draft",
				method: "DELETE",
				endpoint: endpoint("/publications/{aggregateId}/draft"),
				requiresConfirmation: true,
			},
			restoreRevision: {
				id: "publication.restoreRevision",
				kind: "restore",
				label: "Restore revision",
				method: "POST",
				endpoint: endpoint(
					"/publications/{aggregateId}/revisions/{revisionId}/restore",
				),
				requiresConfirmation: true,
			},
			resolveConflict: {
				id: "publication.resolveConflict",
				kind: "resolve-conflict",
				label: "Resolve conflict",
				method: "POST",
				endpoint: endpoint("/publications/{aggregateId}/conflict/resolve"),
			},
		},
		diff: PublicationDiff,
	});
