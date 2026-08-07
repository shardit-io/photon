import type { APIRequestContext, Page } from "@playwright/test";
import { expect, test } from "@playwright/test";

const apiBaseUrl =
	process.env.API_ENDPOINT ?? "http://host.docker.internal:8310/api";

const loginAsSeededAdmin = async (
	page: Page,
	request: APIRequestContext,
	baseURL: string,
) => {
	const response = await request.post(`${apiBaseUrl}/auth/v1/login`, {
		data: {
			email: "admin@init.kz",
			password: "Admin123!",
		},
	});

	expect(response.ok()).toBe(true);

	const payload = (await response.json()) as { token: string };

	await page.context().addCookies([
		{
			name: "token",
			value: payload.token,
			url: baseURL,
			httpOnly: true,
			sameSite: "Lax",
		},
	]);
};

const switchMode = async (
	page: Page,
	mode: "Preview" | "Content" | "Builder",
) => {
	await page.getByRole("button", { name: "Editing mode" }).click();
	await page.getByRole("menuitemradio", { name: mode, exact: true }).click();
};

test("admin dock mode change persists for a seeded admin session", async ({
	page,
	request,
	baseURL,
}) => {
	if (!baseURL) {
		throw new Error("Playwright baseURL is required for cookie-based auth");
	}

	await loginAsSeededAdmin(page, request, baseURL);
	await page.goto("/en", { waitUntil: "domcontentloaded" });

	await expect(
		page.getByRole("button", { name: "Editing mode" }),
	).toBeVisible();
	await expect(
		page.getByRole("button", { name: "Log out", exact: true }),
	).toBeVisible();
	await expect(
		page.locator('[data-testid="photon-workspace-panel"]'),
	).toBeVisible();

	await switchMode(page, "Content");
	await expect
		.poll(() => new URL(page.url()).searchParams.get("mode"))
		.toBe("content");
	await expect(
		page.getByRole("button", { name: "Editing mode" }),
	).toContainText("Content");
	await page.waitForTimeout(800);
	await expect
		.poll(() => new URL(page.url()).searchParams.get("mode"))
		.toBe("content");
	const heading = page.getByRole("heading", {
		name: "One framework, two editor personalities",
	});
	await expect(heading).toBeVisible();
	await heading.click();
	await expect(
		page.locator('input[value="One framework, two editor personalities"]'),
	).toBeVisible();
	const linkedEditableText = page
		.locator('[data-photon-search-target="hero-spotlight::primaryLabel"]')
		.first();
	await expect(linkedEditableText).toBeVisible();
	await linkedEditableText.click({ noWaitAfter: true });
	await expect(
		linkedEditableText.locator("xpath=ancestor::a[1]").locator("input").first(),
	).toBeVisible();
});
