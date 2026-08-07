import { expect, test } from "../support/test";

test("public search popup inherits public theme and links to public pages", async ({
	page,
}) => {
	const pageErrors: string[] = [];
	page.on("pageerror", (error) => {
		pageErrors.push(error.message);
	});

	await page.goto("/en", { waitUntil: "domcontentloaded" });
	const publicRuntime = page.getByTestId("photon-public-runtime");
	const searchButton = publicRuntime
		.locator('button[aria-label="Search the website"]')
		.first();
	const dialog = publicRuntime.getByTestId("photon-dialog-content").first();

	await expect(publicRuntime).toBeVisible();
	await expect(searchButton).toBeVisible();

	for (let attempt = 0; attempt < 3; attempt += 1) {
		await searchButton.click();

		if (await dialog.isVisible({ timeout: 3000 }).catch(() => false)) {
			break;
		}
	}

	await expect(dialog).toBeVisible();
	await page.getByRole("combobox").fill("we");
	await expect(
		page.locator("[data-photon-search-result-id]").first(),
	).toBeVisible();

	const firstResult = page.locator("[data-photon-search-result-id]").first();
	const firstHref = await firstResult.locator("a").getAttribute("href");
	const styleSnapshot = await dialog.evaluate((element) => {
		const dialogStyles = getComputedStyle(element);
		const resultStyles = getComputedStyle(
			document.querySelector("[data-photon-search-result-id]") as HTMLElement,
		);

		return {
			dialogBackground: dialogStyles.backgroundColor,
			dialogBorder: dialogStyles.borderColor,
			resultBackground: resultStyles.backgroundColor,
			resultBorder: resultStyles.borderColor,
		};
	});

	expect(firstHref).toContain("photon-search-query=we");
	expect(firstHref).not.toContain("/photon-admin");
	expect(styleSnapshot.dialogBackground).not.toBe("rgba(0, 0, 0, 0)");
	expect(styleSnapshot.resultBackground).not.toBe("rgba(0, 0, 0, 0)");
	expect(styleSnapshot.dialogBorder).not.toBe("rgb(248, 251, 255)");
	expect(styleSnapshot.resultBorder).not.toBe("rgb(248, 251, 255)");

	await firstResult.locator("a").click();
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photon-search-query"))
		.toBe("we");
	await expect(page.getByTestId("photon-public-runtime")).toBeVisible();
	await expect(page.getByText("The page hit a runtime fault")).toHaveCount(0);
	await expect(
		page.getByText("The application shell failed to boot"),
	).toHaveCount(0);
	expect(pageErrors).toEqual([]);
});
