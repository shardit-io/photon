"use client";

import type { PhotonStudioPresenceParticipant } from "../types";

type CanvasBlockPresenceOverlayProps = {
	blockId: string;
	participants: readonly PhotonStudioPresenceParticipant[];
};

export const CanvasBlockPresenceOverlay = ({
	blockId,
	participants,
}: CanvasBlockPresenceOverlayProps) => {
	const remoteParticipants = participants.filter(
		(participant) =>
			!participant.isSelf &&
			participant.status !== "offline" &&
			participant.target?.kind === "block" &&
			participant.target.blockId === blockId,
	);

	if (remoteParticipants.length === 0) {
		return null;
	}

	return (
		<div
			className="pointer-events-none absolute bottom-5 left-5 z-20 flex max-w-[calc(100%-2.5rem)] flex-wrap gap-2"
			data-testid={`photon-canvas-presence-${blockId}`}
		>
			{remoteParticipants.slice(0, 3).map((participant) => (
				<div
					key={participant.sessionId}
					className="rounded-full border px-3 py-1.5 text-xs font-semibold shadow-[var(--photon-builder-card-shadow)]"
					style={{
						borderColor: "var(--photon-builder-border-strong)",
						background: "var(--photon-builder-accent-soft)",
						color: "var(--photon-builder-accent-text)",
					}}
				>
					{participant.actor.label}
				</div>
			))}
			{remoteParticipants.length > 3 ? (
				<div
					className="rounded-full border px-3 py-1.5 text-xs font-semibold"
					style={{
						borderColor: "var(--photon-builder-border-strong)",
						background: "var(--photon-builder-panel-solid)",
						color: "var(--photon-builder-text-muted)",
					}}
				>
					+{remoteParticipants.length - 3}
				</div>
			) : null}
		</div>
	);
};
