import type { Page } from "@playwright/test";
import { expect, test } from "@playwright/test";

const siteTabSelector = '[data-testid="photon-settings-tab-site"]';
const siteDesignPanelSelector =
	'[data-testid="photon-site-settings-panel-design"]';
const currentPresetSelector = '[data-testid="photon-design-current-preset"]';
const currentColorSchemeSelector =
	'[data-testid="photon-design-current-color-scheme"]';
const currentSetupSelector = '[data-testid="photon-design-current-setup"]';
const heroSelector = '[data-testid="marketing-demo-hero-spotlight"]';
const pageSettingsSurfaceSelector =
	'[data-testid="photon-page-settings-surface"]';
const builderThemeRootSelector = '[data-testid="photon-builder-theme-root"]';
const dockSelector = '[data-testid="photon-editor-dock"]';
const toolbarSelector = '[data-testid="photon-canvas-toolbar"] > div';
const sidebarSelector =
	'[data-testid="photon-builder-sidebar-left"][aria-hidden="false"]';
const inspectorSidebarSelector =
	'[data-testid="photon-builder-sidebar-right"][aria-hidden="false"]';
const settingsShellSelector = '[data-testid="photon-builder-settings-shell"]';
const pageBrowserTriggerSelector =
	'[data-testid="photon-editor-page-browser-trigger"]';
const pageBrowserNewPageSelector =
	'[data-testid="photon-page-browser-new-page"]';
const pageBrowserCreateDialogSelector =
	'[data-testid="photon-page-browser-create-dialog"]';
const pageBrowserCreateNameSelector =
	'[data-testid="photon-page-browser-create-name"]';
const jsonEditorFeaturesSelector =
	'[data-testid="photon-json-field-editor-input-features"]';
const marketingDemoSurfaceSelector = "[data-marketing-demo-surface-style]";

type PresetExpectation = {
	id: string;
	label: string;
	colorSchemeId: string;
	colorSchemeLabel: string;
	variant: string;
	backgroundColor: string;
	accentColor: string;
	appearance: "light" | "dark";
	frameless?: boolean;
};

type SchemeExpectation = {
	id: string;
	label: string;
	backgroundColor: string;
	accentColor: string;
	appearance: "light" | "dark";
};

const presetMatrix: PresetExpectation[] = [
	{
		id: "aurora-current",
		label: "Aurora Current",
		colorSchemeId: "midnight-aqua",
		colorSchemeLabel: "Midnight Aqua",
		variant: "default",
		backgroundColor: "#081321",
		accentColor: "#14b8a6",
		appearance: "dark",
	},
	{
		id: "init-landing",
		label: "Init Landing",
		colorSchemeId: "",
		colorSchemeLabel: "",
		variant: "air",
		backgroundColor: "#f8f3ed",
		accentColor: "#dc1f2f",
		appearance: "light",
		frameless: true,
	},
];

const readStyleProperty = async (
	page: Page,
	selector: string,
	property: string,
) =>
	page.evaluate(
		({ styleSelector, styleProperty }) => {
			const element = document.querySelector(styleSelector);

			return element
				? getComputedStyle(element).getPropertyValue(styleProperty).trim()
				: null;
		},
		{ styleSelector: selector, styleProperty: property },
	);

const readInheritedStyleProperty = async (
	page: Page,
	selector: string,
	property: string,
) =>
	page.locator(selector).evaluate((element, styleProperty) => {
		return getComputedStyle(element).getPropertyValue(styleProperty).trim();
	}, property);

const readElementStyles = async (page: Page, selector: string) =>
	page.locator(selector).evaluate((element) => {
		const styles = getComputedStyle(element);

		return {
			backgroundColor: styles.backgroundColor,
			borderTopWidth: styles.borderTopWidth,
			borderRadius: styles.borderTopLeftRadius,
			boxShadow: styles.boxShadow,
			className:
				"className" in element && typeof element.className === "string"
					? element.className
					: "",
		};
	});

const readComputedProperty = async (
	page: Page,
	selector: string,
	property: keyof CSSStyleDeclaration,
) =>
	page
		.locator(selector)
		.evaluate(
			(element, cssProperty) => getComputedStyle(element)[cssProperty] ?? null,
			property,
		);

const readMarketingDemoSurfaces = async (page: Page) =>
	page.locator(marketingDemoSurfaceSelector).evaluateAll((elements) =>
		elements.map((element) => {
			const styles = getComputedStyle(element);

			return {
				variant: element.getAttribute("data-marketing-demo-variant"),
				surfaceStyle: element.getAttribute("data-marketing-demo-surface-style"),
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

const isEffectivelyNoShadow = (value: string) =>
	value === "none" || !/[1-9]/.test(value);

const seedBuilderSurfacePreference = async (
	page: Page,
	mode: "canvas" | "settings",
) => {
	await page.evaluate(async (nextMode) => {
		const locale =
			document.documentElement.lang.trim().toLowerCase() ||
			window.location.pathname.split("/").filter(Boolean)[0] ||
			"default";
		const candidates = new Set<string>();
		const registerPath = (candidatePath: string) => {
			const normalizedPath = candidatePath.trim();

			if (!normalizedPath || normalizedPath === "/") {
				candidates.add(`photon:draft:${locale}:home`);
				return;
			}

			candidates.add(
				`photon:draft:${locale}:${normalizedPath
					.replace(/^\/+/, "")
					.replace(/\/+$/, "")
					.replace(/[^a-zA-Z0-9/-]+/g, "-")}`,
			);
		};

		registerPath(window.location.pathname);

		const pathSegments = window.location.pathname.split("/").filter(Boolean);

		if (pathSegments[0]?.toLowerCase() === locale) {
			registerPath(`/${pathSegments.slice(1).join("/")}`);
		}

		for (const key of candidates) {
			window.localStorage.setItem(`${key}:builder-surface`, nextMode);
		}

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

				for (const key of candidates) {
					store.put(nextMode, `${key}:builder-surface`);
				}

				transaction.oncomplete = () => {
					database.close();
					resolve();
				};
				transaction.onerror = () => reject(transaction.error);
				transaction.onabort = () => reject(transaction.error);
			};
		});
	}, mode);
};

const gotoBuilderPage = async (page: Page) => {
	let lastError: unknown = null;

	for (let attempt = 0; attempt < 3; attempt += 1) {
		try {
			await page.goto("/en?mode=builder", { waitUntil: "domcontentloaded" });
			return;
		} catch (error) {
			lastError = error;
			await page.waitForTimeout(1_000);
		}
	}

	throw lastError;
};

const tryWaitForSettingsSurface = async (page: Page, timeout = 1_500) => {
	try {
		await expect(page.locator(pageSettingsSurfaceSelector)).toBeVisible({
			timeout,
		});
		return true;
	} catch {
		return false;
	}
};

const tryWaitForCanvasSurface = async (page: Page, timeout = 1_500) => {
	try {
		await expect(page.locator(heroSelector)).toBeVisible({ timeout });
		return true;
	} catch {
		return false;
	}
};

const clickBuilderSurfaceToggle = async (
	page: Page,
	mode: "canvas" | "settings",
) => {
	const targetLocator =
		(await page
			.locator(`[data-testid="photon-canvas-surface-mode-${mode}"]`)
			.count()) > 0
			? page
					.locator(`[data-testid="photon-canvas-surface-mode-${mode}"]`)
					.first()
			: page
					.getByRole("button", {
						name: mode === "settings" ? "Settings" : "Canvas",
						exact: true,
					})
					.first();
	const targetVisible =
		mode === "settings" ? tryWaitForSettingsSurface : tryWaitForCanvasSurface;

	if ((await targetLocator.count()) === 0) {
		throw new Error(`Builder surface toggle missing for mode: ${mode}`);
	}

	for (const click of [
		() => targetLocator.click({ force: true, timeout: 2_500 }),
		() =>
			targetLocator.evaluate((element) => {
				if (element instanceof HTMLElement) {
					element.click();
				}
			}),
	]) {
		await click();

		if (await targetVisible(page, 8_000)) {
			return true;
		}
	}

	return false;
};

const openSiteDesignSettings = async (page: Page) => {
	await gotoBuilderPage(page);
	await expect(page).toHaveURL(/\/en(?:\?mode=builder)?$/);
	await expect(page.locator(heroSelector)).toBeVisible();

	if (!(await tryWaitForSettingsSurface(page, 750))) {
		await seedBuilderSurfacePreference(page, "settings");
		await gotoBuilderPage(page);
	}

	if (!(await tryWaitForSettingsSurface(page, 2_500))) {
		if (!(await clickBuilderSurfaceToggle(page, "settings"))) {
			throw new Error("Unable to open builder settings surface");
		}
	}

	await expect(page.locator(pageSettingsSurfaceSelector)).toBeVisible({
		timeout: 10_000,
	});
	await page.locator(siteTabSelector).click();
	await expect(page.locator(siteDesignPanelSelector)).toBeVisible({
		timeout: 10_000,
	});
};

const switchBuilderSurface = async (
	page: Page,
	mode: "canvas" | "settings",
) => {
	if (
		!(await (mode === "settings"
			? tryWaitForSettingsSurface(page, 750)
			: tryWaitForCanvasSurface(page, 750)))
	) {
		if (!(await clickBuilderSurfaceToggle(page, mode))) {
			throw new Error(`Unable to switch builder surface to ${mode}`);
		}
	}

	if (mode === "canvas") {
		await expect(page.locator(heroSelector)).toBeVisible({ timeout: 10_000 });
		await expect(page.locator(sidebarSelector)).toBeVisible({
			timeout: 10_000,
		});
		return;
	}

	await expect(page.locator(pageSettingsSurfaceSelector)).toBeVisible({
		timeout: 10_000,
	});
	await page.locator(siteTabSelector).click();
	await expect(page.locator(siteDesignPanelSelector)).toBeVisible({
		timeout: 10_000,
	});
};

const applyPreset = async (page: Page, preset: PresetExpectation) => {
	await page
		.locator(`[data-testid="photon-design-preset-${preset.id}"]`)
		.click();
	await expect(page.locator(currentPresetSelector)).toContainText(preset.label);
	await expect(page.locator(currentColorSchemeSelector)).toContainText(
		preset.colorSchemeLabel,
	);
	await expect
		.poll(() => readStyleProperty(page, "main", "--photon-site-background"))
		.toBe(preset.backgroundColor);
	await expect
		.poll(() => readStyleProperty(page, "main", "--photon-site-accent"))
		.toBe(preset.accentColor);
};

const applyColorScheme = async (page: Page, colorScheme: SchemeExpectation) => {
	await page
		.locator(`[data-testid="photon-color-scheme-${colorScheme.id}"]`)
		.click();
	await expect(page.locator(currentColorSchemeSelector)).toContainText(
		colorScheme.label,
	);
	await expect
		.poll(() => readStyleProperty(page, "main", "--photon-site-background"))
		.toBe(colorScheme.backgroundColor);
	await expect
		.poll(() => readStyleProperty(page, "main", "--photon-site-accent"))
		.toBe(colorScheme.accentColor);
};

const readBuilderThemeSnapshot = async (page: Page) => {
	const [panelSolid, accentStrong, sidebarPanel] = await Promise.all([
		readInheritedStyleProperty(
			page,
			builderThemeRootSelector,
			"--photon-builder-panel-solid",
		),
		readInheritedStyleProperty(
			page,
			builderThemeRootSelector,
			"--photon-builder-accent-strong",
		),
		readInheritedStyleProperty(page, sidebarSelector, "--photon-builder-panel"),
	]);

	return {
		panelSolid,
		accentStrong,
		sidebarPanel,
		panelLuminance: relativeLuminance(panelSolid),
		sidebarLuminance: relativeLuminance(sidebarPanel),
	};
};

const openCreatePageDialog = async (page: Page) => {
	await page.locator(pageBrowserTriggerSelector).click();
	await expect(page.locator(pageBrowserNewPageSelector)).toBeVisible();
	await page.locator(pageBrowserNewPageSelector).click();
	await expect(page.locator(pageBrowserCreateDialogSelector)).toBeVisible();
};

const assertBuilderControlsRespectTheme = async (
	page: Page,
	appearance: "light" | "dark",
) => {
	await switchBuilderSurface(page, "canvas");
	await expect(page.locator(sidebarSelector)).toBeVisible();
	await expect(page.locator(inspectorSidebarSelector)).toBeVisible();

	await openCreatePageDialog(page);

	const dialogPanelColor = await readInheritedStyleProperty(
		page,
		pageBrowserCreateDialogSelector,
		"--photon-builder-panel-solid",
	);
	const dialogPanelLuminance = relativeLuminance(dialogPanelColor);
	const dialogInputBackground = await readComputedProperty(
		page,
		pageBrowserCreateNameSelector,
		"backgroundColor",
	);
	const dialogInputLuminance = relativeLuminance(dialogInputBackground ?? "");

	expect(dialogPanelColor).not.toBe("");
	expect(dialogPanelLuminance).not.toBeNull();
	expect(dialogInputBackground).not.toBeNull();
	expect(dialogInputLuminance).not.toBeNull();

	await page.keyboard.press("Escape");
	await expect(page.locator(pageBrowserCreateDialogSelector)).toBeHidden();

	await page
		.locator("main")
		.getByRole("heading", { name: "One framework, two editor personalities" })
		.click();

	const inspectorJsonEditor = page
		.locator(`${jsonEditorFeaturesSelector}:visible`)
		.first();

	await expect(inspectorJsonEditor).toBeVisible();

	const jsonEditorBackground = await inspectorJsonEditor.evaluate(
		(element) => getComputedStyle(element).backgroundColor,
	);
	const jsonEditorLuminance = relativeLuminance(jsonEditorBackground ?? "");

	expect(jsonEditorBackground).not.toBeNull();
	expect(jsonEditorLuminance).not.toBeNull();

	if (appearance === "light") {
		expect(dialogPanelLuminance ?? 0).toBeGreaterThan(0.2);
		expect(dialogInputLuminance ?? 0).toBeGreaterThan(0.2);
		expect(jsonEditorLuminance ?? 0).toBeGreaterThan(0.2);
		return;
	}

	expect(dialogPanelLuminance ?? 1).toBeLessThan(0.12);
	expect(dialogInputLuminance ?? 1).toBeLessThan(0.12);
	expect(jsonEditorLuminance ?? 1).toBeLessThan(0.12);
};

test.describe("studio preset controls", () => {
	test("preset selection auto-applies color schemes and rethemes builder chrome", async ({
		page,
	}) => {
		await openSiteDesignSettings(page);
		await expect(page.locator(currentPresetSelector)).toContainText(
			presetMatrix[0].label,
		);
		await expect(page.locator(currentColorSchemeSelector)).toContainText(
			presetMatrix[0].colorSchemeLabel,
		);

		for (const [index, preset] of presetMatrix.entries()) {
			await applyPreset(page, preset);
			await expect
				.poll(() =>
					readStyleProperty(
						page,
						builderThemeRootSelector,
						"--photon-builder-panel",
					),
				)
				.not.toBe("");

			const dockStyles = await readElementStyles(page, dockSelector);
			const dockThemeVar = await readInheritedStyleProperty(
				page,
				dockSelector,
				"--photon-builder-dock-bg",
			);
			const toolbarStyles = await readElementStyles(page, toolbarSelector);
			const toolbarThemeVar = await readInheritedStyleProperty(
				page,
				toolbarSelector,
				"--photon-builder-panel-solid",
			);
			const rootPanelColor = await readInheritedStyleProperty(
				page,
				builderThemeRootSelector,
				"--photon-builder-panel-solid",
			);
			const settingsStyles = await readElementStyles(
				page,
				settingsShellSelector,
			);
			const settingsThemeVar = await readInheritedStyleProperty(
				page,
				settingsShellSelector,
				"--photon-builder-panel-solid",
			);
			const rootPanelLuminance = relativeLuminance(rootPanelColor);
			const settingsLuminance = relativeLuminance(settingsThemeVar);

			expect(dockThemeVar).not.toBe("");
			expect(toolbarThemeVar).not.toBe("");
			expect(toolbarStyles.className).toContain("backdrop-blur");
			expect(settingsThemeVar).not.toBe("");
			expect(settingsStyles.className).toContain("rounded-[34px]");
			expect(rootPanelLuminance).not.toBeNull();
			expect(settingsLuminance).not.toBeNull();

			await switchBuilderSurface(page, "canvas");

			const sidebarStyles = await readElementStyles(page, sidebarSelector);
			let sidebarLuminance: number | null = null;

			for (let attempt = 0; attempt < 6; attempt += 1) {
				const sidebarThemeVar = await readInheritedStyleProperty(
					page,
					sidebarSelector,
					"--photon-builder-panel",
				);
				sidebarLuminance = relativeLuminance(sidebarThemeVar);

				if (sidebarLuminance !== null) {
					break;
				}

				await page.waitForTimeout(250);
			}

			expect(sidebarLuminance).not.toBeNull();

			if (preset.appearance === "light") {
				expect(rootPanelLuminance ?? 0).toBeGreaterThan(0.2);
				expect(settingsLuminance ?? 0).toBeGreaterThan(0.2);
				expect(sidebarLuminance ?? 0).toBeGreaterThan(0.2);
			} else {
				expect(rootPanelLuminance ?? 1).toBeLessThan(0.12);
				expect(settingsLuminance ?? 1).toBeLessThan(0.12);
				expect(sidebarLuminance ?? 1).toBeLessThan(0.12);
			}

			if (preset.id === "aurora-current" || preset.id === "init-landing") {
				await assertBuilderControlsRespectTheme(page, preset.appearance);
			}

			if (index < presetMatrix.length - 1) {
				await switchBuilderSurface(page, "settings");
			}
		}
	});

	test("frameless presets switch the full marketing-demo surface family away from framed shells", async ({
		page,
	}) => {
		await openSiteDesignSettings(page);
		await applyPreset(page, presetMatrix[0]);
		await switchBuilderSurface(page, "canvas");
		await expect(page.locator(heroSelector)).toHaveAttribute(
			"data-marketing-demo-variant",
			"default",
		);

		const defaultSurfaces = await readMarketingDemoSurfaces(page);

		expect(defaultSurfaces).toHaveLength(8);
		expect(
			defaultSurfaces.every((surface) => surface.surfaceStyle === "framed"),
		).toBe(true);
		expect(
			defaultSurfaces.some((surface) =>
				/\b(border|rounded-)/.test(surface.className),
			),
		).toBe(true);

		for (const preset of presetMatrix.filter(
			(candidate) => candidate.frameless,
		)) {
			await switchBuilderSurface(page, "settings");
			await applyPreset(page, preset);
			await switchBuilderSurface(page, "canvas");
			await expect(page.locator(heroSelector)).toHaveAttribute(
				"data-marketing-demo-variant",
				preset.variant,
			);

			const surfaces = await readMarketingDemoSurfaces(page);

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

	test("changing only the color scheme keeps the preset selected but marks it customized", async ({
		page,
	}) => {
		const preset = presetMatrix.find(
			(candidate) => candidate.id === "init-landing",
		);
		const swappedScheme = {
			id: "ember-noir",
			label: "Ember Noir",
			backgroundColor: "#140d0b",
			accentColor: "#f97316",
			appearance: "dark" as const,
		};

		if (!preset) {
			throw new Error("Expected init-landing preset in matrix");
		}

		await openSiteDesignSettings(page);
		await applyPreset(page, preset);
		await switchBuilderSurface(page, "canvas");
		const lightSnapshot = await readBuilderThemeSnapshot(page);
		expect(lightSnapshot.panelLuminance ?? 0).toBeGreaterThan(0.2);
		expect(lightSnapshot.sidebarLuminance ?? 0).toBeGreaterThan(0.2);
		await assertBuilderControlsRespectTheme(page, "light");
		await switchBuilderSurface(page, "settings");
		await applyColorScheme(page, swappedScheme);
		await switchBuilderSurface(page, "canvas");
		await expect
			.poll(async () => {
				const nextSnapshot = await readBuilderThemeSnapshot(page);

				return nextSnapshot.panelSolid === lightSnapshot.panelSolid
					? null
					: nextSnapshot.panelSolid;
			})
			.not.toBeNull();
		const darkSnapshot = await readBuilderThemeSnapshot(page);
		await assertBuilderControlsRespectTheme(page, swappedScheme.appearance);
		await switchBuilderSurface(page, "settings");

		const presetCard = page.locator(
			`[data-testid="photon-design-preset-card-${preset.id}"]`,
		);

		await expect(page.locator(currentPresetSelector)).toContainText(
			preset.label,
		);
		await expect(page.locator(currentPresetSelector)).toContainText(
			"Custom mix",
		);
		await expect(page.locator(currentColorSchemeSelector)).toContainText(
			swappedScheme.label,
		);
		await expect(page.locator(currentSetupSelector)).toContainText(
			"Custom mix",
		);
		await expect(presetCard).toContainText("Customized");
		await expect(presetCard).not.toContainText("Applied");
		expect(darkSnapshot.panelSolid).not.toBe(lightSnapshot.panelSolid);
		expect(darkSnapshot.accentStrong).not.toBe(lightSnapshot.accentStrong);
		expect(darkSnapshot.sidebarPanel).not.toBe(lightSnapshot.sidebarPanel);
		expect(darkSnapshot.panelLuminance ?? 1).toBeLessThan(0.12);
		expect(darkSnapshot.sidebarLuminance ?? 1).toBeLessThan(0.12);
	});
});
