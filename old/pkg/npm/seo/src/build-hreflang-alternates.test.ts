import assert from "node:assert/strict";
import test from "node:test";
import { buildHreflangAlternates } from "./build-hreflang-alternates.js";

test("buildHreflangAlternates emits only active locales for public bundle", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/en/about",
		currentLocale: "en",
		locales: [
			{ code: "en", status: "active", isDefault: true },
			{ code: "ru", status: "active" },
			{ code: "de", status: "draft" },
			{ code: "fr", status: "inactive" },
		],
	});

	assert.equal(result.en, "/en/about");
	assert.equal(result.ru, "/ru/about");
	assert.equal(result["x-default"], "/en/about");
	assert.ok(!("de" in result));
	assert.ok(!("fr" in result));
});

test("buildHreflangAlternates includes draft locales when publicOnly=false", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/en/about",
		currentLocale: "en",
		locales: [
			{ code: "en", status: "active", isDefault: true },
			{ code: "de", status: "draft" },
			{ code: "fr", status: "inactive" },
		],
		publicOnly: false,
	});

	assert.equal(result.en, "/en/about");
	assert.equal(result.de, "/de/about");
	assert.ok(!("fr" in result));
	assert.ok(!("x-default" in result));
});

test("buildHreflangAlternates handles root path", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/en",
		currentLocale: "en",
		locales: [
			{ code: "en", status: "active", isDefault: true },
			{ code: "ru", status: "active" },
		],
	});

	assert.equal(result.en, "/en");
	assert.equal(result.ru, "/ru");
	assert.equal(result["x-default"], "/en");
});

test("buildHreflangAlternates handles nested paths", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/ru/blog/post-123",
		currentLocale: "ru",
		locales: [
			{ code: "en", status: "active", isDefault: true },
			{ code: "ru", status: "active" },
		],
	});

	assert.equal(result.en, "/en/blog/post-123");
	assert.equal(result.ru, "/ru/blog/post-123");
});

test("buildHreflangAlternates produces absolute URLs when metadataBase is set", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/en/about",
		currentLocale: "en",
		locales: [
			{ code: "en", status: "active", isDefault: true },
			{ code: "ru", status: "active" },
		],
		metadataBase: "https://example.com",
	});

	assert.equal(result.en, "https://example.com/en/about");
	assert.equal(result.ru, "https://example.com/ru/about");
	assert.equal(result["x-default"], "https://example.com/en/about");
});

test("buildHreflangAlternates accepts URL instance for metadataBase", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/en/about",
		currentLocale: "en",
		locales: [{ code: "en", status: "active", isDefault: true }],
		metadataBase: new URL("https://example.com"),
	});

	assert.equal(result.en, "https://example.com/en/about");
});

test("buildHreflangAlternates skips x-default when no default locale present", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/en/about",
		currentLocale: "en",
		locales: [
			{ code: "en", status: "active" },
			{ code: "ru", status: "active" },
		],
	});

	assert.ok(!("x-default" in result));
});

test("buildHreflangAlternates strips an unrecognized locale prefix gracefully", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/about",
		currentLocale: "en",
		locales: [
			{ code: "en", status: "active", isDefault: true },
			{ code: "ru", status: "active" },
		],
	});

	assert.equal(result.en, "/en/about");
	assert.equal(result.ru, "/ru/about");
});

test("buildHreflangAlternates treats locales without status field as active", () => {
	const result = buildHreflangAlternates({
		currentPathname: "/en/about",
		currentLocale: "en",
		locales: [{ code: "en", isDefault: true }, { code: "ru" }],
	});

	assert.equal(result.en, "/en/about");
	assert.equal(result.ru, "/ru/about");
});
