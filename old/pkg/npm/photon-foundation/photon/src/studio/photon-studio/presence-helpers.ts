import type { PhotonSelectedField } from "../../types";
import type {
	PhotonStudioPresenceCursor,
	PhotonStudioPresenceParticipant,
	PhotonStudioPresenceTarget,
} from "../types";

export const createPhotonStudioPresenceTarget = (
	selectedField: PhotonSelectedField | null,
	selectedBlockId: string | null,
): PhotonStudioPresenceTarget | null => {
	if (selectedField) {
		const path = selectedField.path;

		if (path.startsWith("page.")) {
			return {
				kind: "page",
				label: `Editing ${path.replace(/^page\./u, "page ")}`,
				blockId: selectedField.blockId,
				fieldPath: path,
				path,
			};
		}

		if (path.startsWith("site.")) {
			return {
				kind: "site",
				label: `Editing ${path.replace(/^site\./u, "site ")}`,
				blockId: selectedField.blockId,
				fieldPath: path,
				path,
			};
		}

		return {
			kind: "field",
			label: `Editing ${path}`,
			blockId: selectedField.blockId,
			fieldPath: path,
			path,
		};
	}

	if (selectedBlockId) {
		return {
			kind: "block",
			label: `Editing block ${selectedBlockId}`,
			blockId: selectedBlockId,
			path: selectedBlockId,
		};
	}

	return null;
};

export const createPhotonStudioPresenceCursor = (
	target: PhotonStudioPresenceTarget | null,
	updatedAt: string,
): PhotonStudioPresenceCursor | null =>
	target
		? {
				target,
				updatedAt,
			}
		: null;

export const mergePhotonStudioPresenceParticipants = (
	participants: readonly PhotonStudioPresenceParticipant[],
	nextParticipants: readonly PhotonStudioPresenceParticipant[],
): PhotonStudioPresenceParticipant[] => {
	const next = new Map(
		participants.map((participant) => [participant.sessionId, participant]),
	);

	for (const participant of nextParticipants) {
		next.set(participant.sessionId, participant);
	}

	return Array.from(next.values());
};
