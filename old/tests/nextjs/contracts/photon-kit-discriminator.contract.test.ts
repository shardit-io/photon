import assert from "node:assert/strict";
import test from "node:test";

import {
	createPhotonKit,
	isPhotonInstallableKit,
	photonSystemKit,
	type PhotonInstallableKit,
	type PhotonRegistryEntry,
} from "@init/photon";
import { photonSystemKit as photonPublicSystemKit } from "@init/photon/public";
import { resolvePhotonSystemKitOverride } from "@init/photon-nextjs/client";
import { authPhotonKit } from "@init/auth-photon";
import { authPublicPhotonKit } from "@init/auth-photon/public";
import { commercePhotonKit } from "@init/commerce-photon";
import { commercePublicPhotonKit } from "@init/commerce-photon/public";
import { publicationPhotonKit } from "@init/publication-photon";
import { publicationPublicPhotonKit } from "@init/publication-photon/public";
import { settingsPhotonKit } from "@init/settings-photon";
import { seoPhotonKit } from "@init/seo-photon";
import { marketplacesPhotonKit } from "@init/photon-marketplaces-kit";
import { marketplacesPublicPhotonKit } from "@init/photon-marketplaces-kit/public";
import { marketingPhotonKit } from "@init/photon-base-kit/module";
import { basePublicPhotonKit } from "@init/photon-base-kit/public";

const installableKits: ReadonlyArray<readonly [string, PhotonInstallableKit]> = [
	["authPhotonKit", authPhotonKit],
	["authPublicPhotonKit", authPublicPhotonKit],
	["commercePhotonKit", commercePhotonKit],
	["commercePublicPhotonKit", commercePublicPhotonKit],
	["publicationPhotonKit", publicationPhotonKit],
	["publicationPublicPhotonKit", publicationPublicPhotonKit],
	["settingsPhotonKit", settingsPhotonKit],
	["seoPhotonKit", seoPhotonKit],
	["marketplacesPhotonKit", marketplacesPhotonKit],
	["marketplacesPublicPhotonKit", marketplacesPublicPhotonKit],
	["marketingPhotonKit", marketingPhotonKit],
	["basePublicPhotonKit", basePublicPhotonKit],
];

const systemKits: ReadonlyArray<readonly [string, PhotonInstallableKit]> = [
	["photonSystemKit", photonSystemKit],
	["photonPublicSystemKit", photonPublicSystemKit],
];

test("every shipped installable kit carries kind:'photon-installable-kit'", () => {
	for (const [name, kit] of installableKits) {
		assert.equal(
			kit.kind,
			"photon-installable-kit",
			`${name} must have kind:'photon-installable-kit'`,
		);
		assert.equal(isPhotonInstallableKit(kit), true, `${name} must narrow as installable`);
	}
});

test("system kits carry kind:'photon-system-kit' and narrow as installable", () => {
	for (const [name, kit] of systemKits) {
		assert.equal(
			kit.kind,
			"photon-system-kit",
			`${name} must have kind:'photon-system-kit'`,
		);
		assert.equal(isPhotonInstallableKit(kit), true, `${name} must narrow as installable`);
	}
});

test("isPhotonInstallableKit rejects PhotonModule entries (no 'modules' duck-typing)", () => {
	const moduleEntry = {
		kind: "photon-module" as const,
		module: "fake-module",
		label: "Fake",
		blocks: [],
	};
	assert.equal(isPhotonInstallableKit(moduleEntry), false);

	const moduleWithoutKind = {
		module: "fake-module",
		label: "Fake",
		blocks: [],
	} as unknown as PhotonRegistryEntry;
	assert.equal(
		isPhotonInstallableKit(moduleWithoutKind),
		false,
		"untagged module-shaped entry must not be misidentified as a kit",
	);

	const kitShapedButUntagged = {
		key: "x",
		label: "x",
		modules: [],
	} as unknown as PhotonRegistryEntry;
	assert.equal(
		isPhotonInstallableKit(kitShapedButUntagged),
		false,
		"kit-shaped entries without an explicit kind literal must NOT be treated as installable",
	);
});

test("createPhotonKit defaults kind to 'photon-installable-kit' and respects explicit kind", () => {
	const defaulted = createPhotonKit({ key: "x", label: "X", modules: [] });
	assert.equal(defaulted.kind, "photon-installable-kit");

	const explicit = createPhotonKit({
		kind: "photon-system-kit",
		key: "y",
		label: "Y",
		modules: [],
	});
	assert.equal(explicit.kind, "photon-system-kit");
});

const customKit: PhotonInstallableKit = createPhotonKit({
	kind: "photon-system-kit",
	key: "custom-system",
	label: "Custom System",
	modules: [],
});

test("resolvePhotonSystemKitOverride: undefined falls through to default", () => {
	const result = resolvePhotonSystemKitOverride(undefined, photonSystemKit);
	assert.equal(result, photonSystemKit);
});

test("resolvePhotonSystemKitOverride: explicit value replaces default", () => {
	const result = resolvePhotonSystemKitOverride(customKit, photonSystemKit);
	assert.equal(result, customKit);
});

test("resolvePhotonSystemKitOverride: function receives default and result replaces", () => {
	let observed: PhotonRegistryEntry | undefined;
	const result = resolvePhotonSystemKitOverride(
		({ systemKit }) => {
			observed = systemKit;
			return customKit;
		},
		photonSystemKit,
	);
	assert.equal(observed, photonSystemKit);
	assert.equal(result, customKit);
});

test("resolvePhotonSystemKitOverride: function returning null disables system kit", () => {
	const result = resolvePhotonSystemKitOverride(() => null, photonSystemKit);
	assert.equal(result, null);
});

test("resolvePhotonSystemKitOverride: explicit null disables system kit", () => {
	const result = resolvePhotonSystemKitOverride(null, photonSystemKit);
	assert.equal(result, null);
});

test("resolvePhotonSystemKitOverride works for publicSystemKit slot too", () => {
	const result = resolvePhotonSystemKitOverride(customKit, photonPublicSystemKit);
	assert.equal(result, customKit);
	const fallthrough = resolvePhotonSystemKitOverride(undefined, photonPublicSystemKit);
	assert.equal(fallthrough, photonPublicSystemKit);
});
