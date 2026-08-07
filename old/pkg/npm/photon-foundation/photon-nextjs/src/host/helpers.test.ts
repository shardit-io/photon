import assert from "node:assert/strict";
import test from "node:test";
import {
	buildPhotonHostWorkspaceSelection,
	getPhotonHostWorkspaceSelectionFromSearchParams,
	resolvePhotonHostCurrentWorkspace,
	shouldHydratePhotonHostResolvedPage,
} from "./helpers";

test("host workspace normalization strips branch-head revision ids from writable selections", () => {
	const workspace = resolvePhotonHostCurrentWorkspace({
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "main",
				revisionId: "rev-7",
				readonly: true,
			},
			headRevisionId: "rev-7",
			profileName: "Aurora Current",
			branchLabel: "main",
			revisionLabel: "Seed revision",
			readonlyReason: "revision",
		},
		capabilities: {
			isReadonlyRevision: false,
		},
	});

	assert.deepEqual(workspace, {
		ref: {
			profileId: "profile-a",
			branch: "main",
			readonly: false,
		},
		headRevisionId: "rev-7",
		profileName: "Aurora Current",
		branchLabel: "main",
		revisionLabel: null,
		readonlyReason: null,
	});
	assert.deepEqual(buildPhotonHostWorkspaceSelection(workspace), {
		profileId: "profile-a",
		branch: "main",
		revisionId: null,
	});
});

test("host workspace normalization preserves detached revisions for readonly review mode", () => {
	const workspace = resolvePhotonHostCurrentWorkspace({
		workspace: {
			ref: {
				profileId: "profile-a",
				branch: "main",
				revisionId: "rev-7",
				readonly: true,
			},
			headRevisionId: "rev-9",
			revisionLabel: "Seed revision",
			readonlyReason: "revision",
		},
		capabilities: {
			isReadonlyRevision: true,
		},
	});

	assert.deepEqual(workspace, {
		ref: {
			profileId: "profile-a",
			branch: "main",
			revisionId: "rev-7",
			readonly: true,
		},
		headRevisionId: "rev-9",
		revisionLabel: "Seed revision",
		readonlyReason: "revision",
	});
	assert.deepEqual(buildPhotonHostWorkspaceSelection(workspace), {
		profileId: "profile-a",
		branch: "main",
		revisionId: "rev-7",
	});
});

test("host workspace selection resolves from search params and falls back branch to main", () => {
	const searchParams = new URLSearchParams({
		photonProfile: "profile-b",
		photonRevision: "rev-3",
	});

	assert.deepEqual(
		getPhotonHostWorkspaceSelectionFromSearchParams(searchParams, {
			profile: "photonProfile",
			branch: "photonBranch",
			revision: "photonRevision",
		}),
		{
			profileId: "profile-b",
			branch: "main",
			revisionId: "rev-3",
		},
	);
	assert.equal(
		getPhotonHostWorkspaceSelectionFromSearchParams(
			new URLSearchParams(),
			{
				profile: "photonProfile",
				branch: "photonBranch",
				revision: "photonRevision",
			},
		),
		null,
	);
});

test("host resolved page hydration skips SSR-matched workspace pages", () => {
	const currentSelection = {
		profileId: "profile-a",
		branch: "main",
		revisionId: null,
	};
	const initialWorkspace = {
		ref: {
			profileId: "profile-a",
			branch: "main",
		},
		headRevisionId: "rev-9",
	};

	assert.equal(
		shouldHydratePhotonHostResolvedPage({
			isDemoAccess: false,
			currentSelection,
			canApplyInitialResolvedPage: true,
			currentHeadRevisionId: "rev-9",
			initialWorkspace,
		}),
		false,
	);
	assert.equal(
		shouldHydratePhotonHostResolvedPage({
			isDemoAccess: false,
			currentSelection,
			canApplyInitialResolvedPage: true,
			currentHeadRevisionId: "rev-10",
			initialWorkspace,
		}),
		true,
		"changed branch head should still refresh the page",
	);
	assert.equal(
		shouldHydratePhotonHostResolvedPage({
			isDemoAccess: false,
			currentSelection,
			canApplyInitialResolvedPage: false,
			currentHeadRevisionId: "rev-9",
			initialWorkspace,
		}),
		true,
		"mismatched workspace snapshots still need reconciliation",
	);
	assert.equal(
		shouldHydratePhotonHostResolvedPage({
			isDemoAccess: false,
			currentSelection: null,
			canApplyInitialResolvedPage: true,
			currentHeadRevisionId: null,
			initialWorkspace: null,
		}),
		false,
		"public/non-workspace pages should keep the SSR page without client refetch",
	);
});
