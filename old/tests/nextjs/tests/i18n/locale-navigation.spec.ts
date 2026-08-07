import { expect, test } from "@playwright/test";

test.describe("website locale navigation", () => {
	test("EN routes keep english lang and prefixed utility links", async ({
		request,
	}) => {
		const response = await request.get("/en");
		const html = await response.text();

		expect(response.ok()).toBeTruthy();
		expect(html).toContain('<html lang="en"');
		expect(html).toContain('data-photon-locale-option="ru"');
		expect(html).toContain('data-photon-header-utility-link="/blog"');
		expect(html).toContain('href="/en/blog"');
	});

	test("RU routes keep russian lang, unprefixed utility links, and redirect /ru to /", async ({
		request,
	}) => {
		const response = await request.get("/", {
			headers: {
				Cookie: "NEXT_LOCALE=ru",
			},
		});
		const html = await response.text();
		const redirectedResponse = await request.get("/ru", {
			maxRedirects: 0,
		});

		expect(response.ok()).toBeTruthy();
		expect(html).toContain('<html lang="ru"');
		expect(html).toContain('data-photon-locale-option="en"');
		expect(html).toContain('data-photon-header-utility-link="/blog"');
		expect(html).toContain('href="/blog"');
		expect(redirectedResponse.status()).toBe(307);
		expect(redirectedResponse.headers().location).toBe("/");
	});
});
