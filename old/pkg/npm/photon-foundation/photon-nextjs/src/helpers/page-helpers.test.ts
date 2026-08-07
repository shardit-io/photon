import assert from "node:assert/strict";
import test from "node:test";
import {
	primePhotonSdkMessages,
	resolvePhotonSdkMessages,
	shouldLoadPhotonSdkMessages,
} from "./page-helpers";

test("message priming seeds the dynamic locale cache for first render lookup", () => {
	const dynamicMessages = new Map<string, Record<string, unknown>>();

	assert.equal(
		primePhotonSdkMessages(dynamicMessages, "ru", {
			photon: {
				system: {
					siteHeader: {
						block: {
							label: "Шапка сайта",
						},
					},
				},
			},
		}),
		true,
	);
	assert.deepEqual(
		resolvePhotonSdkMessages({
			staticMessages: {},
			dynamicMessages,
			locale: "ru",
			defaultLocale: "en",
		}),
		{
			photon: {
				system: {
					siteHeader: {
						block: {
							label: "Шапка сайта",
						},
					},
				},
			},
		},
	);
});

test("message loading guard skips locales already provided by static or dynamic catalogs", () => {
	const dynamicMessages = new Map<string, Record<string, unknown>>([
		["ru", { photon: { site: "dynamic" } }],
	]);

	assert.equal(
		shouldLoadPhotonSdkMessages({
			staticMessages: {
				en: { photon: { site: "static" } },
			},
			dynamicMessages,
			locale: "en",
		}),
		false,
	);
	assert.equal(
		shouldLoadPhotonSdkMessages({
			staticMessages: {},
			dynamicMessages,
			locale: "ru",
		}),
		false,
	);
	assert.equal(
		shouldLoadPhotonSdkMessages({
			staticMessages: {},
			dynamicMessages,
			locale: "fr",
		}),
		true,
	);
});

test("message lookup falls back to the default interface locale catalog", () => {
	assert.deepEqual(
		resolvePhotonSdkMessages({
			staticMessages: {
				en: {
					photon: {
						system: {
							language: {
								label: "Language",
							},
						},
					},
				},
			},
			dynamicMessages: new Map<string, Record<string, unknown>>(),
			locale: "ru",
			defaultLocale: "en",
		}),
		{
			photon: {
				system: {
					language: {
						label: "Language",
					},
				},
			},
		},
	);
});
