import { expect, test } from "@playwright/test";
import { marketingDemoDesignPresets } from "@init/photon-base-kit/themes";

test("package visual matrix renders every registered theme with usable component chrome", async ({
	page,
}) => {
	await page.goto(
		"/iframe.html?id=test-stand-package-visual-matrix--themes&viewMode=story",
		{ waitUntil: "networkidle" },
	);

	const themeSections = page.locator('[data-testid^="theme-"]');
	await expect(themeSections).toHaveCount(marketingDemoDesignPresets.length);

	for (const preset of marketingDemoDesignPresets) {
		const section = page.getByTestId(`theme-${preset.id}`);
		await expect(section).toBeVisible();
		await expect(section.getByRole("heading", { name: preset.label })).toBeVisible();
		await expect(section.getByRole("tab", { name: "Builder" })).toBeVisible();
		await expect(section.getByRole("tab", { name: "Preview" })).toBeVisible();

		const box = await section.boundingBox();
		expect(box?.width ?? 0, `${preset.id} should have rendered width`).toBeGreaterThan(480);
		expect(box?.height ?? 0, `${preset.id} should have rendered height`).toBeGreaterThan(180);

		const colors = await section.evaluate((element) => {
			const style = getComputedStyle(element);

			return {
				accent: style.getPropertyValue("--photon-site-accent").trim(),
				background: style.getPropertyValue("--photon-site-background").trim(),
				text: style.getPropertyValue("--photon-site-text").trim(),
			};
		});

		expect(colors.accent, `${preset.id} should expose accent color`).toBeTruthy();
		expect(colors.background, `${preset.id} should expose background color`).toBeTruthy();
		expect(colors.text, `${preset.id} should expose text color`).toBeTruthy();
		expect(new Set(Object.values(colors)).size).toBeGreaterThan(1);
	}

	const unnamedButtons = await page
		.locator('[data-testid^="theme-"] button')
		.evaluateAll((buttons) =>
			buttons
				.map(
					(button) =>
						button.getAttribute("aria-label") ??
						button.textContent?.trim() ??
						button.getAttribute("title") ??
						"",
				)
				.filter((name) => name === ""),
		);
	expect(unnamedButtons).toHaveLength(0);

	const screenshot = await page.screenshot({ fullPage: true });
	expect(
		screenshot.byteLength,
		"rendered Storybook matrix screenshot should not be blank",
	).toBeGreaterThan(50_000);
});

test("package-owned Storybook stories render through the aggregate runner", async ({
	page,
}) => {
	await page.goto(
		"/iframe.html?id=packages-ui-visual-matrix--themes&viewMode=story",
		{ waitUntil: "networkidle" },
	);
	await expect(page.getByTestId("ui-package-theme-light-editor")).toBeVisible();
	await expect(page.getByTestId("ui-package-theme-dark-runtime")).toBeVisible();
	await expect(
		page.getByTestId("ui-package-theme-light-editor").getByRole("tab", {
			name: "Builder",
		}),
	).toBeVisible();

	await page.goto(
		"/iframe.html?id=packages-photon-base-kit-visual-matrix--themes&viewMode=story",
		{ waitUntil: "networkidle" },
	);
	await expect(
		page.locator('[data-testid^="base-kit-package-theme-"]'),
	).toHaveCount(marketingDemoDesignPresets.length);
	await expect(
		page
			.getByTestId("base-kit-package-theme-aurora-current")
			.getByText("Package-owned visual coverage"),
	).toBeVisible();
});
