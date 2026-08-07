import { loginAsSeededAdminByCookie } from "../support/auth";
import {
	activateEditableTextInput,
	expectModeQuery,
	gotoWebsite,
} from "../support/photon";
import { expect, test } from "../support/test";

const heroTitlePath = [
	"hero-spotlight::title",
	"init-landing-hero::title",
] as const;
const pageSaveMatcher = /\/photon\/v1\/pages\//;

const waitForSuccessfulPageSave = async (
	page: Parameters<typeof gotoWebsite>[0],
	trigger: () => Promise<void>,
) => {
	const saveResponse = page.waitForResponse(
		(response) =>
			response.request().method() === "PUT" &&
			pageSaveMatcher.test(response.url()) &&
			response.status() === 200,
	);

	await trigger();
	await saveResponse;
	await page.waitForTimeout(250);
};

test("content mode turns editable text into an input and persists the saved value", async ({
	baseURL,
	page,
	request,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	await page.reload({ waitUntil: "domcontentloaded" });
	await gotoWebsite(page, "/en", new URLSearchParams({ mode: "content" }));
	await expectModeQuery(page, "content");

	const nextTitle = `content-mode-title-${Date.now()}`;
	const input = await activateEditableTextInput(page, heroTitlePath);
	await input.press("ControlOrMeta+A");
	await input.press("Backspace");
	await input.pressSequentially(nextTitle);
	await waitForSuccessfulPageSave(page, async () => {
		await page
			.getByRole("button", { name: /Draft pending|Saving|Saved/ })
			.click();
	});

	await page.reload({ waitUntil: "domcontentloaded" });
	await expect(page.getByRole("heading", { name: nextTitle })).toBeVisible();
});

test("builder mode keeps inline text editable and saves the backend-backed change", async ({
	baseURL,
	page,
	request,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	await page.reload({ waitUntil: "domcontentloaded" });
	await gotoWebsite(page, "/en", new URLSearchParams({ mode: "builder" }));
	await expectModeQuery(page, "builder");

	const nextTitle = `builder-mode-title-${Date.now()}`;
	const input = await activateEditableTextInput(page, heroTitlePath);
	await input.press("ControlOrMeta+A");
	await input.press("Backspace");
	await input.pressSequentially(nextTitle);
	await waitForSuccessfulPageSave(page, async () => {
		await page
			.getByRole("button", { name: /Draft pending|Saving|Saved/ })
			.click();
	});

	await page.reload({ waitUntil: "domcontentloaded" });
	await expect(page.getByRole("heading", { name: nextTitle })).toBeVisible();
});
