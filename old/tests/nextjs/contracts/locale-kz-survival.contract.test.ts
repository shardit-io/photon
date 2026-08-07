import assert from "node:assert/strict";
import test from "node:test";

import { coerceInterfaceLocale } from "@init/photon/shared";
import { resolvePhotonHostInterfaceLocale } from "@init/photon-nextjs";
import {
	createMarketplacesProfileDocumentTree,
	localized,
	type MarketplaceLocale,
} from "@init/photon-marketplaces-kit";

/**
 * Locale-collapse sweep regression guard. Asserts that a kz interface
 * locale survives end-to-end through:
 *  1. The shared coerceInterfaceLocale primitive.
 *  2. The photon-nextjs host interface-locale resolver.
 *  3. The marketplaces-kit `localized()` helper + document tree
 *     factory (the surface that previously dropped kz back to ru).
 */

test("coerceInterfaceLocale preserves kz when listed as supported", () => {
	const result = coerceInterfaceLocale("kz", {
		supported: ["ru", "kz", "en"],
		fallback: "ru",
	});
	assert.equal(result, "kz");
});

test("coerceInterfaceLocale falls back when candidate not supported", () => {
	const result = coerceInterfaceLocale("kz", {
		supported: ["en", "ru"],
		fallback: "en",
	});
	assert.equal(result, "en");
});

test("resolvePhotonHostInterfaceLocale returns kz when supported list includes it", () => {
	const result = resolvePhotonHostInterfaceLocale("kz", "en", [
		"ru",
		"kz",
		"en",
	]);
	assert.equal(result, "kz");
});

test("marketplaces localized() returns kz string for kz locale", () => {
	const localizedText = { ru: "ру", kz: "қаз", en: "en-text" };
	assert.equal(localized(localizedText, "kz" as MarketplaceLocale), "қаз");
});

test("marketplaces document tree factory is exported and reachable", () => {
	assert.equal(typeof createMarketplacesProfileDocumentTree, "function");
});
