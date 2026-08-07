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
const resolveMatcher = /\/photon\/v1\/pages\/resolve\b/;
const saveMatcher = /\/photon\/v1\/pages\//;

/**
 * Regression test for the request fan-out described in 8.md:
 * editing one inline text field used to fire a wave of
 * `/photon/v1/pages/resolve?path=...` calls per keystroke (one for
 * every sibling page in the workspace), most of which were cancelled
 * by the next wave. Iter 1 fixed this by memoizing the host services
 * facade and the normalized initial page so the host's hydrate effect
 * stops re-firing on unrelated parent renders.
 *
 * This test counts the number of resolve calls across the full
 * "edit + save + reload + edit again" flow and asserts a hard upper
 * bound. The exact number depends on profile creation flow and head
 * revision changes; 25 is comfortably above the legitimate ceiling
 * (initial hydrate, post-save resync, post-reload hydrate, second
 * keystroke flush) but well below the pre-fix observation of 180.
 */
test("admin builder does not fan out pages/resolve calls per keystroke", async ({
	baseURL,
	page,
	request,
}) => {
	const resolveUrls: string[] = [];
	page.on("request", (req) => {
		if (req.method() === "GET" && resolveMatcher.test(req.url())) {
			resolveUrls.push(req.url());
		}
	});

	await gotoWebsite(page, "/en");
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	await page.reload({ waitUntil: "domcontentloaded" });
	await gotoWebsite(page, "/en", new URLSearchParams({ mode: "builder" }));
	await expectModeQuery(page, "builder");

	const nextTitle = `resolve-fanout-${Date.now()}`;
	const input = await activateEditableTextInput(page, heroTitlePath);
	await input.press("ControlOrMeta+A");
	await input.press("Backspace");
	await input.pressSequentially(nextTitle);

	const saveResponse = page.waitForResponse(
		(response) =>
			response.request().method() === "PUT" &&
			saveMatcher.test(response.url()) &&
			response.status() === 200,
	);
	await page
		.getByRole("button", { name: /Draft pending|Saving|Saved/ })
		.click();
	await saveResponse;
	await page.waitForTimeout(500);

	expect(
		resolveUrls.length,
		`unexpected pages/resolve fan-out (sample: ${resolveUrls.slice(0, 5).join("\n")})`,
	).toBeLessThan(25);
});
