import assert from "node:assert/strict";
import test from "node:test";
import * as photonPackage from "@init/photon";
import { sanitizePhotonLinkHref } from "../../pkg/npm/photon-foundation/photon/src/helpers/link-url";
import {
	normalizePhotonSelectionForMode,
	resolvePhotonMode,
} from "../../pkg/npm/photon-foundation/photon/src/sdk/mode";
import {
	applyWorkspaceSelectionToSearchParams,
	getWorkspaceSelectionFromSearchParamRecord,
	getWorkspaceSelectionFromSearchParams,
} from "../../pkg/npm/photon-foundation/photon-nextjs/src/helpers/workspace-query";

/* package-api-coverage
[
	{
		"importPath": "@init/photon",
		"suite": "fast-state",
		"mode": "source-contract",
		"behavior": "mode, selection, and public link helpers execute through package source",
		"assertions": [
			"resolvePhotonMode(\"builder\", false)",
			"normalizePhotonSelectionForMode(selection, \"builder\")",
			"sanitizePhotonLinkHref(\"java&#x0A;script:alert(1)\")"
		]
	}
]
*/

test("editor mode state does not preserve read-only revision pins in mutable modes", () => {
	const selection = {
		profileId: "profile-a",
		branch: "main",
		revisionId: "revision-old",
	};

	assert.equal(typeof photonPackage, "object");
	assert.deepEqual(normalizePhotonSelectionForMode(selection, "preview"), {
		profileId: "profile-a",
		branch: "main",
		revisionId: "revision-old",
	});
	assert.deepEqual(normalizePhotonSelectionForMode(selection, "builder"), {
		profileId: "profile-a",
		branch: "main",
		revisionId: null,
	});
	assert.deepEqual(normalizePhotonSelectionForMode(selection, "content"), {
		profileId: "profile-a",
		branch: "main",
		revisionId: null,
	});
});

test("mode route state falls back to preview for visitors and unknown query values", () => {
	assert.equal(resolvePhotonMode("builder", true), "builder");
	assert.equal(resolvePhotonMode("content", true), "content");
	assert.equal(resolvePhotonMode("preview", true), "preview");
	assert.equal(resolvePhotonMode("builder", false), "preview");
	assert.equal(resolvePhotonMode("content", false), "preview");
	assert.equal(resolvePhotonMode("bad-mode", true), "preview");
	assert.equal(resolvePhotonMode(["content", "builder"], true), "content");
});

test("workspace query state updates the selected profile without leaking stale revision state", () => {
	const params = new URLSearchParams(
		"locale=en&photonProfile=old-profile&photonBranch=main&photonRevision=old-revision",
	);

	applyWorkspaceSelectionToSearchParams(params, {
		profileId: "new-profile",
		branch: "draft",
		revisionId: null,
	});

	assert.equal(params.get("locale"), "en");
	assert.equal(params.get("photonProfile"), "new-profile");
	assert.equal(params.get("photonBranch"), "draft");
	assert.equal(params.has("photonRevision"), false);
	assert.deepEqual(getWorkspaceSelectionFromSearchParams(params), {
		profileId: "new-profile",
		branch: "draft",
		revisionId: undefined,
	});
});

test("locale route records use the active query value instead of keeping previous locale arrays", () => {
	assert.deepEqual(
		getWorkspaceSelectionFromSearchParamRecord({
			photonProfile: ["profile-from-current-locale", "profile-from-old-locale"],
			photonBranch: "main",
			photonRevision: ["revision-current", "revision-old"],
		}),
		{
			profileId: "profile-from-current-locale",
			branch: "main",
			revisionId: "revision-current",
		},
	);
});

test("website search result links are sanitized before navigation", () => {
	assert.equal(sanitizePhotonLinkHref("/en/services"), "/en/services");
	assert.equal(sanitizePhotonLinkHref("?search=hero"), "?search=hero");
	assert.equal(sanitizePhotonLinkHref("java&#x0A;script:alert(1)"), "#");
	assert.equal(sanitizePhotonLinkHref("//evil.example/path"), "#");
});
