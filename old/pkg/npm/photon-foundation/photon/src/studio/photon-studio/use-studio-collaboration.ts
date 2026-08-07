"use client";

import { startTransition, useEffect, useMemo, useRef, useState } from "react";
import * as Y from "yjs";
import { clonePhotonValue } from "../../helpers/path";
import type {
	PhotonDocument,
	PhotonPageSettings,
	PhotonResources,
	PhotonSelectedField,
	PhotonSite,
	PhotonWorkspaceCapabilities,
	PhotonWorkspaceDescriptor,
} from "../../types";
import {
	createPhotonYDoc,
	createPhotonYDocFromSnapshot,
	encodePhotonYDocSnapshot,
	readPhotonYDocBlocks,
	replacePhotonYDocBlocks,
} from "../crdt";
import type {
	PhotonStudioCollaborationConfig,
	PhotonStudioPresenceParticipant,
} from "../types";
import {
	createPhotonStudioPresenceCursor,
	createPhotonStudioPresenceTarget,
	mergePhotonStudioPresenceParticipants,
} from "./presence-helpers";

const REMOTE_UPDATE_ORIGIN = "photon-collaboration-remote";

type UseStudioCollaborationProps = {
	collaboration?: PhotonStudioCollaborationConfig;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	site: PhotonSite;
	workspace?: PhotonWorkspaceDescriptor;
	capabilities?: Partial<PhotonWorkspaceCapabilities>;
	selectedField: PhotonSelectedField | null;
	selectedBlockId: string | null;
	replaceState: (
		document: PhotonDocument,
		resources?: PhotonResources,
		pageSettings?: PhotonPageSettings,
		site?: PhotonSite,
		options?: {
			workspace?: PhotonWorkspaceDescriptor;
			capabilities?: Partial<PhotonWorkspaceCapabilities>;
		},
	) => void;
};

type CollaborationMessage =
	| {
			type: "body-update";
			sessionId: string;
			update: string;
	  }
	| {
			type: "presence";
			participant: PhotonStudioPresenceParticipant;
	  };

const snapshotStorageKey = (room: string) =>
	`photon:collaboration:${room}:snapshot`;
const sessionStorageKey = (room: string) =>
	`photon:collaboration:${room}:session`;
const roomChannelName = (room: string) => `photon-collaboration:${room}`;

const encodeUpdate = (update: Uint8Array) =>
	btoa(String.fromCharCode(...Array.from(update)));

const decodeUpdate = (encoded: string) =>
	Uint8Array.from(atob(encoded), (char) => char.charCodeAt(0));

const blocksFingerprint = (document: Pick<PhotonDocument, "blocks">) =>
	JSON.stringify(document.blocks);

const participantIsStale = (
	participant: PhotonStudioPresenceParticipant,
	offlineAfterMs: number,
) => {
	const lastSeenAt = participant.lastSeenAt
		? Date.parse(participant.lastSeenAt)
		: Number.NaN;

	if (Number.isNaN(lastSeenAt)) {
		return false;
	}

	return Date.now() - lastSeenAt > offlineAfterMs;
};

const normalizeParticipants = (
	participants: PhotonStudioPresenceParticipant[],
	selfSessionId: string | null,
	offlineAfterMs: number,
) =>
	participants
		.map((participant) => ({
			...participant,
			isSelf: participant.sessionId === selfSessionId,
			status: participantIsStale(participant, offlineAfterMs)
				? ("offline" as const)
				: ("online" as const),
		}))
		.filter(
			(participant) =>
				participant.status === "online" ||
				participant.sessionId === selfSessionId,
		);

export const useStudioCollaboration = ({
	collaboration,
	document,
	resources,
	pageSettings,
	site,
	workspace,
	capabilities,
	selectedField,
	selectedBlockId,
	replaceState,
}: UseStudioCollaborationProps) => {
	const [participants, setParticipants] = useState<
		PhotonStudioPresenceParticipant[]
	>(() => collaboration?.presence.initialParticipants ?? []);
	const [isBodyDirty, setIsBodyDirty] = useState(false);
	const ydocRef = useRef<Y.Doc | null>(null);
	const latestDocumentRef = useRef(document);
	const latestResourcesRef = useRef(resources);
	const latestPageSettingsRef = useRef(pageSettings);
	const latestSiteRef = useRef(site);
	const latestWorkspaceRef = useRef(workspace);
	const latestCapabilitiesRef = useRef(capabilities);
	const selectedFieldRef = useRef(selectedField);
	const selectedBlockIdRef = useRef(selectedBlockId);
	const sessionIdRef = useRef<string | null>(null);
	const lastPersistedFingerprintRef = useRef(blocksFingerprint(document));
	const channelRef = useRef<BroadcastChannel | null>(null);

	useEffect(() => {
		latestDocumentRef.current = document;
		latestResourcesRef.current = resources;
		latestPageSettingsRef.current = pageSettings;
		latestSiteRef.current = site;
		latestWorkspaceRef.current = workspace;
		latestCapabilitiesRef.current = capabilities;
		selectedFieldRef.current = selectedField;
		selectedBlockIdRef.current = selectedBlockId;
		setIsBodyDirty(
			collaboration
				? blocksFingerprint(document) !== lastPersistedFingerprintRef.current
				: false,
		);
	}, [
		capabilities,
		collaboration,
		document,
		pageSettings,
		resources,
		selectedBlockId,
		selectedField,
		site,
		workspace,
	]);

	useEffect(() => {
		lastPersistedFingerprintRef.current = blocksFingerprint(document);
	}, [collaboration?.provider.room]);

	useEffect(() => {
		if (!collaboration || typeof window === "undefined") {
			setParticipants([]);
			ydocRef.current = null;
			channelRef.current?.close();
			channelRef.current = null;
			sessionIdRef.current = null;
			setIsBodyDirty(false);
			return;
		}

		const room = collaboration.provider.room;
		const snapshot = window.localStorage.getItem(snapshotStorageKey(room)) ?? null;
		const ydoc = snapshot
			? createPhotonYDocFromSnapshot(snapshot)
			: createPhotonYDoc(latestDocumentRef.current.blocks);
		const initialSnapshot = snapshot ?? encodePhotonYDocSnapshot(ydoc);
		const storedSessionId = window.sessionStorage.getItem(sessionStorageKey(room));
		const sessionId =
			storedSessionId ??
			collaboration.presence.self.sessionId ??
			window.crypto.randomUUID();
		const offlineAfterMs = collaboration.presence.offlineAfterMs;
		const channel =
			typeof BroadcastChannel === "undefined"
				? null
				: new BroadcastChannel(roomChannelName(room));

		ydocRef.current = ydoc;
		channelRef.current = channel;
		sessionIdRef.current = sessionId;
		lastPersistedFingerprintRef.current = blocksFingerprint(document);
		window.sessionStorage.setItem(sessionStorageKey(room), sessionId);
		window.localStorage.setItem(snapshotStorageKey(room), initialSnapshot);
		setParticipants(
			normalizeParticipants(
				collaboration.presence.initialParticipants,
				sessionId,
				offlineAfterMs,
			),
		);

		const syncStoreFromDoc = () => {
			const nextBlocks = readPhotonYDocBlocks(ydoc);
			const currentDocument = latestDocumentRef.current;

			if (blocksFingerprint({ blocks: nextBlocks }) === blocksFingerprint(currentDocument)) {
				return;
			}

			startTransition(() => {
				replaceState(
					{
						...clonePhotonValue(currentDocument),
						blocks: clonePhotonValue(nextBlocks),
						updatedAt: new Date().toISOString(),
					},
					clonePhotonValue(latestResourcesRef.current),
					clonePhotonValue(latestPageSettingsRef.current),
					clonePhotonValue(latestSiteRef.current),
					{
						workspace: latestWorkspaceRef.current,
						capabilities: latestCapabilitiesRef.current,
					},
				);
			});
		};

		const publishPresence = (action: "connect" | "heartbeat" | "disconnect") => {
			const actor = collaboration.presence.self;
			const now = new Date().toISOString();
			const target =
				action === "disconnect"
					? null
					: createPhotonStudioPresenceTarget(
							selectedFieldRef.current,
							selectedBlockIdRef.current,
						);
			const cursor =
				action === "disconnect"
					? null
					: createPhotonStudioPresenceCursor(target, now);
			const participant: PhotonStudioPresenceParticipant = {
				sessionId,
				actor: {
					id: actor.id,
					type: actor.type,
					label: actor.label,
					sessionId,
				},
				editingTarget: target?.label ?? null,
				target,
				cursor,
				status: action === "disconnect" ? "offline" : "online",
				isSelf: true,
				lastSeenAt: now,
			};

			setParticipants((current) =>
				normalizeParticipants(
					mergePhotonStudioPresenceParticipants(current, [participant]),
					sessionId,
					offlineAfterMs,
				),
			);
			channel?.postMessage({
				type: "presence",
				participant,
			} satisfies CollaborationMessage);

			const payload = {
				action,
				sessionId,
				sessionToken: collaboration.provider.token,
				editingTarget: target?.label ?? null,
				target,
				cursor,
			};
			const applyRemoteParticipants = (
				data:
					| {
							participants?: unknown;
					  }
					| null
					| void,
			) => {
				if (!Array.isArray(data?.participants)) {
					return;
				}

				setParticipants((current) =>
					normalizeParticipants(
						mergePhotonStudioPresenceParticipants(
							current,
							data.participants as PhotonStudioPresenceParticipant[],
						),
						sessionId,
						offlineAfterMs,
					),
				);
			};

			if (collaboration.presenceTransport) {
				void collaboration
					.presenceTransport(payload)
					.then(applyRemoteParticipants)
					.catch(() => {});
				return;
			}

			if (!collaboration.presenceEndpoint) {
				return;
			}

			void fetch(collaboration.presenceEndpoint, {
				method: "POST",
				headers: {
					"Content-Type": "application/json",
				},
				body: JSON.stringify(payload),
				keepalive: action === "disconnect",
				credentials: "include",
			})
				.then(async (response) => {
					if (!response.ok) {
						return;
					}

					const data = (await response.json().catch(() => null)) as
						| { participants?: unknown }
						| null;

					if (!Array.isArray(data?.participants)) {
						return;
					}

					applyRemoteParticipants(data);
				})
				.catch(() => {});
		};

		const handleUpdate = (update: Uint8Array, origin: unknown) => {
			window.localStorage.setItem(snapshotStorageKey(room), encodePhotonYDocSnapshot(ydoc));
			setIsBodyDirty(
				blocksFingerprint(latestDocumentRef.current) !==
					lastPersistedFingerprintRef.current,
			);

			if (origin !== REMOTE_UPDATE_ORIGIN) {
				channel?.postMessage({
					type: "body-update",
					sessionId,
					update: encodeUpdate(update),
				} satisfies CollaborationMessage);
			}

			syncStoreFromDoc();
		};

		ydoc.on("update", handleUpdate);
		channel?.addEventListener("message", (event: MessageEvent<CollaborationMessage>) => {
			const message = event.data;

			if (!message) {
				return;
			}

			if (message.type === "body-update") {
				if (message.sessionId === sessionId) {
					return;
				}

				Y.applyUpdate(ydoc, decodeUpdate(message.update), REMOTE_UPDATE_ORIGIN);
				return;
			}

			if (message.type === "presence") {
				setParticipants((current) =>
					normalizeParticipants(
						mergePhotonStudioPresenceParticipants(current, [
							message.participant,
						]),
						sessionId,
						offlineAfterMs,
					),
				);
			}
		});

		publishPresence("connect");

		const heartbeatId = window.setInterval(() => {
			publishPresence("heartbeat");
			setParticipants((current) =>
				normalizeParticipants(current, sessionId, offlineAfterMs),
			);
		}, Math.max(1000, Math.round(offlineAfterMs / 3)));

		return () => {
			window.clearInterval(heartbeatId);
			publishPresence("disconnect");
			ydoc.off("update", handleUpdate);
			channel?.close();
			channelRef.current = null;
			ydocRef.current = null;
			sessionIdRef.current = null;
		};
	}, [collaboration, replaceState]);

	useEffect(() => {
		if (!collaboration || !ydocRef.current) {
			return;
		}

		const ydocBlocks = readPhotonYDocBlocks(ydocRef.current);

		if (
			blocksFingerprint({ blocks: ydocBlocks }) ===
			blocksFingerprint(document)
		) {
			return;
		}

		replacePhotonYDocBlocks(ydocRef.current, document.blocks);
	}, [collaboration, document]);

	const visibleParticipants = useMemo(() => {
		const selfSessionId = sessionIdRef.current;
		const duplicateLabels = new Map<string, number>();

		for (const participant of participants) {
			duplicateLabels.set(
				participant.actor.label,
				(duplicateLabels.get(participant.actor.label) ?? 0) + 1,
			);
		}

		return normalizeParticipants(
			participants,
			selfSessionId,
			collaboration?.presence.offlineAfterMs ?? 15000,
		).map((participant) => ({
			...participant,
				actor: {
					...participant.actor,
					label:
						(duplicateLabels.get(participant.actor.label) ?? 0) > 1
							? `${participant.actor.label} • ${participant.sessionId.slice(0, 6)}`
							: participant.actor.label,
				},
		}));
	}, [collaboration?.presence.offlineAfterMs, participants]);

	const markPersisted = () => {
		lastPersistedFingerprintRef.current = blocksFingerprint(
			latestDocumentRef.current,
		);
		setIsBodyDirty(false);
	};

	return {
		collaborationDocument: ydocRef.current,
		isBodyDirty,
		markPersisted,
		participants: visibleParticipants,
	};
};
