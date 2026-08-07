import { definePhotonVersionedStateModule } from "@init/photon/sdk";
import { PhotonDocumentDiff } from "./document-diff";

export const photonDocumentVersionedStateModule =
	definePhotonVersionedStateModule({
		aggregateType: "document",
		phpAggregate: "Init\\Photon\\Pages\\Aggregates\\Document",
		label: "Photon document",
		capabilities: {
			history: true,
			preview: true,
			restore: true,
			serverDraft: true,
			localDraft: true,
			conflict: true,
			staleDraft: true,
			release: true,
			publish: true,
			operations: true,
			diff: true,
		},
		labels: {
			"local-draft": { label: "Browser autosave draft" },
			"server-draft": { label: "Server draft" },
			"Init\\Photon\\Pages\\Events\\DocumentCreated": {
				label: "Document created",
				highlight: true,
			},
			"Init\\Photon\\Pages\\Events\\DocumentMetadataUpdated": {
				label: "Metadata updated",
			},
			"Init\\Photon\\Pages\\Events\\DocumentBodyLinked": {
				label: "Body linked",
			},
			"Init\\Photon\\Pages\\Events\\DocumentBodyRebound": {
				label: "Body rebound",
			},
			"Init\\Photon\\Pages\\Events\\DocumentDraftSaved": {
				label: "Draft saved",
			},
			"Init\\Photon\\Pages\\Events\\DocumentPublished": {
				label: "Published",
				highlight: true,
			},
			"Init\\Photon\\Pages\\Events\\DocumentDraftDiscarded": {
				label: "Draft discarded",
			},
			"Init\\Photon\\Pages\\Events\\DocumentStateRestored": {
				label: "Revision restored",
				highlight: true,
			},
			"Init\\Photon\\Pages\\Events\\DocumentLivePromoted": {
				label: "Live promoted",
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
			restoreMetadataRevision: {
				id: "photon.document.restoreMetadataRevision",
				kind: "restore",
				label: "Restore metadata revision",
				method: "POST",
				endpoint: "/photon/v1/versioned-state/restore",
				requiresConfirmation: true,
			},
			saveDraft: {
				id: "photon.document.saveDraft",
				kind: "save-draft",
				label: "Save draft",
				method: "POST",
				endpoint: "/page-studio/v1/pages/{aggregateId}/draft",
			},
			publish: {
				id: "photon.document.publish",
				kind: "publish",
				label: "Publish",
				method: "POST",
				endpoint: "/page-studio/v1/pages/{aggregateId}/publish",
				requiresConfirmation: true,
			},
			discardDraft: {
				id: "photon.document.discardDraft",
				kind: "discard-draft",
				label: "Discard draft",
				method: "DELETE",
				endpoint: "/page-studio/v1/pages/{aggregateId}/draft",
				requiresConfirmation: true,
			},
			resolveConflict: {
				id: "photon.document.resolveConflict",
				kind: "resolve-conflict",
				label: "Resolve conflict",
				method: "POST",
				endpoint: "/page-studio/v1/pages/{aggregateId}/conflict/resolve",
			},
			// "Add to release" stages the page into the active release. It reuses the
			// draft endpoint with a `releaseId` payload (the backend appends the edit
			// release-scoped instead of to the live stream); an omitted `document`
			// stages the page's current payload as-is.
			addToRelease: {
				id: "photon.document.addToRelease",
				kind: "add-to-release",
				label: "Add to release",
				method: "POST",
				endpoint: "/page-studio/v1/pages/{aggregateId}/draft",
			},
		},
		diff: PhotonDocumentDiff,
	});
