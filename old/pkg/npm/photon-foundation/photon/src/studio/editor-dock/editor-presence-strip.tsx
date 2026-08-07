"use client";

import type { PhotonStudioPresenceParticipant } from "../types";

type EditorPresenceStripProps = {
	participants: PhotonStudioPresenceParticipant[];
};

export const EditorPresenceStrip = ({
	participants,
}: EditorPresenceStripProps) => {
	if (participants.length === 0) {
		return null;
	}

	return (
		<div
			className="flex min-w-0 items-center gap-2 overflow-x-auto pb-1"
			data-testid="photon-editor-presence"
		>
			{participants.map((participant) => {
				const targetLabel = participant.target?.label ?? participant.editingTarget;

				return (
					<div
						key={participant.sessionId}
						className="inline-flex shrink-0 items-center gap-2 rounded-full border border-[color:var(--photon-builder-border)] bg-[color:var(--photon-builder-panel-muted)] px-3 py-1.5 text-xs"
						data-testid={`photon-editor-presence-participant-${participant.sessionId}`}
					>
						<span className="font-semibold text-[color:var(--photon-builder-text)]">
							{participant.actor.label}
						</span>
						{targetLabel ? (
							<span className="text-[color:var(--photon-builder-text-muted)]">
								{targetLabel}
							</span>
						) : null}
					</div>
				);
			})}
		</div>
	);
};
