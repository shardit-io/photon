import assert from "node:assert/strict";
import test from "node:test";
import {
	createPhotonStudioPresenceCursor,
	createPhotonStudioPresenceTarget,
	mergePhotonStudioPresenceParticipants,
} from "./presence-helpers";

test("createPhotonStudioPresenceTarget separates field and block awareness", () => {
	assert.deepEqual(
		createPhotonStudioPresenceTarget(
			{ blockId: "hero", path: "props.title" },
			null,
		),
		{
			kind: "field",
			label: "Editing props.title",
			blockId: "hero",
			fieldPath: "props.title",
			path: "props.title",
		},
	);

	assert.deepEqual(createPhotonStudioPresenceTarget(null, "hero"), {
		kind: "block",
		label: "Editing block hero",
		blockId: "hero",
		path: "hero",
	});
});

test("createPhotonStudioPresenceCursor binds cursor awareness to target", () => {
	const target = createPhotonStudioPresenceTarget(null, "hero");

	assert.deepEqual(
		createPhotonStudioPresenceCursor(target, "2026-06-08T10:00:00.000Z"),
		{
			target,
			updatedAt: "2026-06-08T10:00:00.000Z",
		},
	);
});

test("mergePhotonStudioPresenceParticipants keeps latest backend session state", () => {
	const participants = mergePhotonStudioPresenceParticipants(
		[
			{
				sessionId: "session-1",
				actor: { id: "user-1", type: "user", label: "Casey" },
				editingTarget: "Editing old block",
			},
		],
		[
			{
				sessionId: "session-1",
				actor: { id: "user-1", type: "user", label: "Casey" },
				editingTarget: "Editing block hero",
				target: {
					kind: "block",
					label: "Editing block hero",
					blockId: "hero",
				},
			},
		],
	);

	assert.equal(participants.length, 1);
	assert.equal(participants[0]?.target?.blockId, "hero");
});
