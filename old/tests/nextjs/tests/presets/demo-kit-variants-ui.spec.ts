import { readFileSync } from "node:fs";
import path from "node:path";
import { expect, type Page, test } from "@playwright/test";

const repoRoot = path.resolve(process.cwd(), "..");

const homeDocumentFixture = JSON.parse(
	readFileSync(
		path.join(repoRoot, "laravel/resources/photon/home.document.json"),
		"utf8",
	),
) as {
	id: string;
	name: string;
	route: string;
	updatedAt?: string;
	blocks: unknown[];
};

const heroSelector = '[data-testid="marketing-demo-hero-spotlight"]';
const marketingDemoSurfaceSelector = "[data-marketing-demo-surface-style]";
const galleryToneSelector = "[data-marketing-demo-gallery-tone]";
const galleryItemSelector = '[data-testid="photon-editable-gallery-item"]';
const galleryLabelSelector =
	'[data-testid="photon-editable-gallery-item-label"]';
const galleryCaptionSelector =
	'[data-testid="photon-editable-gallery-item-caption"]';
const proofStripSelector = '[data-testid="marketing-demo-proof-strip"]';

const marketingDemoBlockTypes = [
	"hero-spotlight",
	"proof-strip",
	"feature-grid",
	"media-frame",
	"media-gallery",
	"rich-text",
	"publication-spotlight",
	"command-center-cta",
] as const;

type VariantPreset = {
	presetId: string;
	colorSchemeId: string;
	variant: "air";
	galleryTone: "light";
	frameless?: boolean;
};

const variantPresets: VariantPreset[] = [
	{
		presetId: "init-landing",
		colorSchemeId: "",
		variant: "air",
		galleryTone: "light",
		frameless: true,
	},
];

const parseRgb = (value: string) => {
	const match = value.match(
		/rgba?\(\s*([\d.]+)(?:\s*,\s*|\s+)([\d.]+)(?:\s*,\s*|\s+)([\d.]+)/i,
	);

	if (!match) {
		return null;
	}

	return {
		r: Number(match[1]),
		g: Number(match[2]),
		b: Number(match[3]),
	};
};

const relativeLuminance = (value: string) => {
	const rgb = parseRgb(value);

	if (!rgb) {
		return null;
	}

	const toChannel = (channel: number) => {
		const normalized = channel / 255;

		return normalized <= 0.03928
			? normalized / 12.92
			: ((normalized + 0.055) / 1.055) ** 2.4;
	};

	return (
		0.2126 * toChannel(rgb.r) +
		0.7152 * toChannel(rgb.g) +
		0.0722 * toChannel(rgb.b)
	);
};

const readRelativeLuminance = async (
	page: Page,
	selector: string,
): Promise<number | null> =>
	page.locator(selector).evaluate((element) => {
		const context = document.createElement("canvas").getContext("2d");

		if (!context) {
			return null;
		}

		context.fillStyle = getComputedStyle(element).color;
		const normalized = context.fillStyle;
		const match =
			normalized.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/i) ??
			normalized.match(/^#([0-9a-f]{6})$/i);

		if (!match) {
			return null;
		}

		const rgb =
			match.length === 4
				? {
						r: Number(match[1]),
						g: Number(match[2]),
						b: Number(match[3]),
					}
				: {
						r: Number.parseInt(match[1].slice(0, 2), 16),
						g: Number.parseInt(match[1].slice(2, 4), 16),
						b: Number.parseInt(match[1].slice(4, 6), 16),
					};
		const toChannel = (channel: number) => {
			const normalizedChannel = channel / 255;

			return normalizedChannel <= 0.03928
				? normalizedChannel / 12.92
				: ((normalizedChannel + 0.055) / 1.055) ** 2.4;
		};

		return (
			0.2126 * toChannel(rgb.r) +
			0.7152 * toChannel(rgb.g) +
			0.0722 * toChannel(rgb.b)
		);
	});

const isEffectivelyNoShadow = (value: string) =>
	value === "none" || !/[1-9]/.test(value);

const applyVariantToMarketingDemoBlocks = (
	blocks: unknown[],
	variant: VariantPreset["variant"],
): unknown[] =>
	blocks.map((block) => {
		if (!block || typeof block !== "object") {
			return block;
		}

		const nextBlock = {
			...(block as Record<string, unknown>),
		};

		if (nextBlock.module === "marketing-demo") {
			nextBlock.props = {
				...((nextBlock.props as Record<string, unknown> | undefined) ?? {}),
				variant,
			};
		}

		if (Array.isArray(nextBlock.areas)) {
			nextBlock.areas = nextBlock.areas.map((area) => {
				if (!area || typeof area !== "object") {
					return area;
				}

				return {
					...(area as Record<string, unknown>),
					blocks: applyVariantToMarketingDemoBlocks(
						(area as { blocks?: unknown[] }).blocks ?? [],
						variant,
					),
				};
			});
		}

		return nextBlock;
	});

const createComponentVariants = (
	variant: VariantPreset["variant"],
): Record<string, VariantPreset["variant"]> =>
	Object.fromEntries(
		marketingDemoBlockTypes.map((blockType) => [blockType, variant]),
	);

const seedPresetDraft = async (page: Page, preset: VariantPreset) => {
	const payload = {
		document: {
			...homeDocumentFixture,
			updatedAt: "2026-04-11T00:00:00.000Z",
			blocks: applyVariantToMarketingDemoBlocks(
				homeDocumentFixture.blocks,
				preset.variant,
			),
		},
		resources: {},
		pageSettings: {
			page: {
				name: homeDocumentFixture.name,
				path: homeDocumentFixture.route,
			},
		},
		site: {
			settings: {
				design: {
					presetId: preset.presetId,
					colorSchemeId: preset.colorSchemeId,
					componentVariants: createComponentVariants(preset.variant),
				},
			},
			regions: {},
		},
	};

	await page.evaluate(
		async ({ serializedPayload }) => {
			const storageKey = "photon:draft:en:home";

			window.localStorage.setItem(storageKey, serializedPayload);

			await new Promise<void>((resolve, reject) => {
				const request = window.indexedDB.open("photon-studio", 1);

				request.onupgradeneeded = () => {
					const database = request.result;

					if (!database.objectStoreNames.contains("values")) {
						database.createObjectStore("values");
					}
				};
				request.onerror = () => reject(request.error);
				request.onsuccess = () => {
					const database = request.result;
					const transaction = database.transaction("values", "readwrite");
					const store = transaction.objectStore("values");

					store.put(JSON.parse(serializedPayload), storageKey);

					transaction.oncomplete = () => {
						database.close();
						resolve();
					};
					transaction.onerror = () => reject(transaction.error);
					transaction.onabort = () => reject(transaction.error);
				};
			});
		},
		{ serializedPayload: JSON.stringify(payload) },
	);
};

const gotoSeededBuilder = async (page: Page, preset: VariantPreset) => {
	await page.goto("/en?mode=builder", { waitUntil: "domcontentloaded" });
	await seedPresetDraft(page, preset);
	await page.reload({ waitUntil: "domcontentloaded" });
	await expect(page.locator(heroSelector)).toBeVisible();
	await expect
		.poll(() =>
			page.locator(heroSelector).getAttribute("data-marketing-demo-variant"),
		)
		.toBe(preset.variant);
	await expect
		.poll(async () => {
			const variants = await page
				.locator(marketingDemoSurfaceSelector)
				.evaluateAll((elements) =>
					elements.map((element) =>
						element.getAttribute("data-marketing-demo-variant"),
					),
				);

			return Array.from(new Set(variants.filter(Boolean))).join(",");
		})
		.toBe(preset.variant);
};

test.describe("demo-kit preset rendering", () => {
	test("frameless presets remove card shells across the marketing-demo family", async ({
		page,
	}) => {
		for (const preset of variantPresets.filter(
			(candidate) => candidate.frameless,
		)) {
			await gotoSeededBuilder(page, preset);

			const surfaces = await page
				.locator(marketingDemoSurfaceSelector)
				.evaluateAll((elements) =>
					elements.map((element) => {
						const styles = getComputedStyle(element);

						return {
							variant: element.getAttribute("data-marketing-demo-variant"),
							surfaceStyle: element.getAttribute(
								"data-marketing-demo-surface-style",
							),
							borderTopWidth: styles.borderTopWidth,
							borderRadius: styles.borderTopLeftRadius,
							boxShadow: styles.boxShadow,
							className:
								"className" in element && typeof element.className === "string"
									? element.className
									: "",
						};
					}),
				);

			expect(surfaces).toHaveLength(8);

			for (const surface of surfaces) {
				expect(surface.variant).toBe(preset.variant);
				expect(surface.surfaceStyle).toBe("frameless");
				expect(surface.borderTopWidth).toBe("0px");
				expect(surface.borderRadius).toBe("0px");
				expect(isEffectivelyNoShadow(surface.boxShadow)).toBe(true);
				expect(surface.className).not.toMatch(/\bborder[-\s[]/);
				expect(surface.className).not.toMatch(/\brounded-/);
			}
		}
	});

	test("light presets keep the media gallery on a light tone instead of dark leftovers", async ({
		page,
	}) => {
		for (const preset of variantPresets.filter(
			(candidate) => candidate.galleryTone === "light",
		)) {
			await gotoSeededBuilder(page, preset);
			await expect(page.locator(galleryToneSelector)).toHaveAttribute(
				"data-marketing-demo-gallery-tone",
				"light",
			);

			const labelLuminance = await readRelativeLuminance(
				page,
				`${galleryItemSelector}:first-child ${galleryLabelSelector}`,
			);
			const captionLuminance = await readRelativeLuminance(
				page,
				`${galleryItemSelector}:first-child ${galleryCaptionSelector}`,
			);
			expect(labelLuminance ?? 1).toBeLessThan(0.25);
			expect(captionLuminance ?? 1).toBeLessThan(0.12);
		}
	});
});
