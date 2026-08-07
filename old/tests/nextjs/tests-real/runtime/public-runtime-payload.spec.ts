import {
	getAuthenticatedApiHeaders,
	loginAsSeededAdminByCookie,
} from "../support/auth";
import {
	collectRuntimePayloads,
	createLaravelLogSinceMarker,
	createRequestCounter,
	expectEndpointCountsAtMost,
	expectLaravelLogCountsAtMost,
	expectPublicPayloadHasNoAdminState,
	expectPublicPayloadIsEditorFree,
	profilePreviewPath,
	resolveActiveProfileId,
	resolveSeededCatalogItem,
} from "../support/public-runtime-payload";
import { getApiBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

/* package-api-coverage
[
	{
		"importPath": "@init/photon",
		"suite": "real-stack",
		"mode": "real-browser-ssr",
		"behavior": "public runtime renders nonblank Photon HTML through real browser payloads",
		"assertions": [
			"expect(response?.ok(), \"root public route should respond successfully\").toBe(",
			"expect(html).toContain(\"photon\")",
			"expectPublicPayloadHasNoAdminState(["
		]
	},
	{
		"importPath": "@init/photon/public",
		"suite": "real-stack",
		"mode": "real-browser-ssr",
		"behavior": "public runtime payload excludes editor/admin state in real browser HTML",
		"assertions": [
			"expectPublicPayloadIsEditorFree(serializedPayloads)",
			"expectPublicPayloadHasNoAdminState(serializedPayloads, profileId)",
			"await page.goto(\"/en?mode=preview\""
		]
	},
	{
		"importPath": "@init/photon-nextjs/server",
		"suite": "real-stack",
		"mode": "real-browser-api-db",
		"behavior": "public runtime resolves server resources through real API-backed browser payloads",
		"assertions": [
			"resolveActiveProfileId(page, request)",
			"collectRuntimePayloads(page)",
			"expectEndpointCountsAtMost("
		]
	},
	{
		"importPath": "@init/commerce/client",
		"suite": "real-stack",
		"mode": "real-browser-api-db",
		"behavior": "public commerce page serializes SSR commerce resources through real browser payloads",
		"assertions": [
			"resolveSeededCatalogItem(request)",
			"serializedPayload).toContain(\"commerceProduct\")",
			"serializedPayload).toContain(\"commerceCatalog\")"
		]
	}
]
*/

test("seeded root route renders the default public website nonblank", async ({
	page,
}) => {
	const heading = page.getByRole("heading").first();
	let response = await page.goto("/", { waitUntil: "domcontentloaded" });

	for (let attempt = 0; attempt < 3; attempt += 1) {
		const bodyText = (
			await page
				.locator("body")
				.innerText()
				.catch(() => "")
		).trim();

		if (
			bodyText.length > 120 &&
			(await heading.isVisible({ timeout: 3_000 }).catch(() => false))
		) {
			break;
		}

		await page.waitForTimeout(500);
		response = await page.goto("/", { waitUntil: "domcontentloaded" });
	}

	expect(response?.ok(), "root public route should respond successfully").toBe(
		true,
	);
	expect(new URL(page.url()).pathname).toMatch(/^\/(?:en)?$/);
	expect(page.url()).not.toContain("__photon-admin");
	await expect(page.locator("body")).toBeVisible();
	await expect(heading).toBeVisible();

	const bodyText = (await page.locator("body").innerText()).trim();
	expect(bodyText).toMatch(
		/Photon|Package-first|Редактируйте|Edit the real website|Сайты без лишней сложности|Разрабатываем сайты/i,
	);
	expect(
		bodyText.length,
		"root public route should not render a blank body",
	).toBeGreaterThan(120);
	expect(bodyText).not.toMatch(/not found|404/i);

	const html = await page.content();
	expect(html).toContain("photon");
	expectPublicPayloadHasNoAdminState([
		{
			url: page.url(),
			body: html,
		},
	]);
});

test("anonymous public page does not download editor or studio client payload", async ({
	baseURL,
	page,
	request,
}) => {
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	const profileId = await resolveActiveProfileId(page, request);
	await page.context().clearCookies();
	const payloadCollector = collectRuntimePayloads(page);

	await page.goto("/en?mode=preview", { waitUntil: "domcontentloaded" });
	await expect(page.locator("body")).toBeVisible();
	await expect(page.getByRole("heading").first()).toBeVisible();
	const bodyText = (await page.locator("body").innerText()).trim();
	expect(
		bodyText.length,
		"anonymous public runtime should render nonblank website content",
	).toBeGreaterThan(120);
	expect(bodyText).not.toMatch(/not found|404/i);
	const textResponses = await payloadCollector.settle();
	expect(textResponses.length).toBeGreaterThan(0);

	const serializedPayloads = [
		...textResponses,
		{
			url: page.url(),
			body: await page.content(),
		},
	];

	expectPublicPayloadIsEditorFree(serializedPayloads);
	expectPublicPayloadHasNoAdminState(serializedPayloads, profileId);
	expect(() =>
		expectPublicPayloadIsEditorFree([
			{
				url: "/_next/static/chunks/app.js",
				body: '(ecmascript, async loader) "@dnd-kit/core"',
			},
		]),
	).toThrow();
});

test("public packaged account page resolves through runtime page service", async ({
	page,
}) => {
	const response = await page.goto("/en/account/orders", {
		waitUntil: "domcontentloaded",
	});

	expect(response?.ok(), "packaged account orders page should not 404").toBe(
		true,
	);
	expect(new URL(page.url()).pathname).toBe("/en/account/orders");
	await expect(page.locator("body")).toBeVisible();

	const html = await page.content();
	expect(html).toMatch(/orders|заказ/i);
	expectPublicPayloadHasNoAdminState([
		{
			url: page.url(),
			body: html,
		},
	]);
});

test("authenticated account orders are present in the SSR document", async ({
	baseURL,
	page,
	request,
}) => {
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	const item = await resolveSeededCatalogItem(request);
	const headers = await getAuthenticatedApiHeaders(page);

	const cartResponse = await request.post(
		`${getApiBaseUrl()}/commerce/cart/v1/current/items`,
		{
			data: {
				catalog_item_id: item.id,
				quantity: 1,
				replace: true,
			},
			headers,
		},
	);
	expect(cartResponse.ok()).toBe(true);

	const checkoutResponse = await request.post(
		`${getApiBaseUrl()}/commerce/order/v1/checkout`,
		{
			data: {},
			headers,
		},
	);
	expect(checkoutResponse.ok()).toBe(true);
	const order = (await checkoutResponse.json()) as {
		data?: { number?: string };
	};
	expect(order.data?.number).toBeTruthy();

	const response = await page.goto("/en/account/orders", {
		waitUntil: "domcontentloaded",
	});
	expect(response?.ok()).toBe(true);
	const documentHtml = (await response?.text()) ?? "";
	const orderNumber = order.data?.number ?? "";

	expect(documentHtml).toContain("commerceOrders");
	expect(documentHtml).toContain(orderNumber);
	await expect(page.getByText(orderNumber)).toBeVisible();
});

test("public commerce product page serializes SSR commerce resources", async ({
	page,
	request,
}) => {
	const item = await resolveSeededCatalogItem(request);
	const payloadCollector = collectRuntimePayloads(page);
	const response = await page.goto(`/en/catalog/${item.slug}`, {
		waitUntil: "domcontentloaded",
	});

	expect(
		response?.ok(),
		"seeded commerce product page should render publicly",
	).toBe(true);
	await expect(page.locator("body")).toBeVisible();
	await expect(
		page.getByText(item.name, { exact: false }).first(),
	).toBeVisible();

	const payloads = await payloadCollector.settle();
	const serializedPayload = `${await page.content()}\n${payloads
		.map(({ url, body }) => `${url}\n${body}`)
		.join("\n")}`;

	expect(serializedPayload).toContain("commerceProduct");
	expect(serializedPayload).toContain("commerceCatalog");
	expect(serializedPayload).toContain(item.name);
	expectPublicPayloadHasNoAdminState(
		payloads.concat({
			url: page.url(),
			body: await page.content(),
		}),
	);
});

test("public commerce product page adds a product to the cart", async ({
	page,
	request,
}) => {
	const item = await resolveSeededCatalogItem(request);
	const response = await page.goto(`/en/catalog/${item.slug}`, {
		waitUntil: "domcontentloaded",
	});
	expect(response?.ok()).toBe(true);

	const addResponsePromise = page.waitForResponse(
		(response) =>
			response.url().includes("/api/commerce/cart/v1/current/items") &&
			response.request().method() === "POST",
	);

	await page.getByRole("button", { name: /add to cart/i }).click();
	const addResponse = await addResponsePromise;
	expect(addResponse.ok()).toBe(true);

	await expect(page.getByText(/added to cart/i).first()).toBeVisible();

	const visitorSession = (await page.context().cookies()).find(
		(cookie) => cookie.name === "visitor_session",
	)?.value;
	expect(visitorSession).toBeTruthy();

	const cartResponse = await request.get(
		`${getApiBaseUrl()}/commerce/cart/v1/current`,
		{
			headers: {
				"X-Visitor-Session": visitorSession ?? "",
			},
		},
	);
	expect(cartResponse.ok()).toBe(true);
	const cart = (await cartResponse.json()) as {
		data?: { items?: Array<{ catalog_item_id?: string; quantity?: number }> };
	};

	expect(
		cart.data?.items?.some(
			(cartItem) =>
				cartItem.catalog_item_id === item.id && Number(cartItem.quantity) >= 1,
		),
	).toBe(true);
});

test("authenticated public page payload never serializes the bearer token", async ({
	baseURL,
	page,
	request,
}) => {
	const token = await loginAsSeededAdminByCookie({ baseURL, page, request });
	const payloadCollector = collectRuntimePayloads(page);

	await page.goto("/en?mode=preview", { waitUntil: "domcontentloaded" });
	await expect(page.locator("body")).toBeVisible();
	const payloads = await payloadCollector.settle();

	const serializedPayload = `${await page.content()}\n${payloads
		.map(({ url, body }) => `${url}\n${body}`)
		.join("\n")}`;

	expect(serializedPayload).not.toContain(token);
	expect(serializedPayload).not.toContain(`Bearer ${token}`);
	expect(serializedPayload).not.toContain(`"token":"${token}"`);
});

test("public and admin reloads stay inside API request budgets", async ({
	baseURL,
	page,
	request,
}) => {
	const anonymousCounts = createRequestCounter(page);
	const anonymousLogSince = createLaravelLogSinceMarker();

	await page.goto("/en?mode=preview", { waitUntil: "domcontentloaded" });
	await page.reload({ waitUntil: "domcontentloaded" });
	await expect(page.locator("body")).toBeVisible();

	expectEndpointCountsAtMost(
		anonymousCounts,
		{
			"/api/auth/v1/me": 0,
			"/api/app/v1/account/summary": 0,
			"/api/photon-profiles/v1/workspace": 0,
			"/api/photon/v1/pages/resolve": 0,
			"/api/commerce/catalog/items": 1,
			"/api/commerce/cart/v1/current": 1,
		},
		"anonymous browser network",
	);

	await expectLaravelLogCountsAtMost(
		anonymousLogSince,
		{
			"/api/auth/v1/me": 0,
			"/api/app/v1/account/summary": 0,
			"/api/photon-profiles/v1/workspace": 0,
			"/api/photon/v1/pages/resolve": 4,
			"/api/commerce/catalog/items": 4,
			"/api/commerce/cart/v1/current": 4,
		},
		"anonymous Laravel logs",
	);

	await page.context().clearCookies();
	const adminCounts = createRequestCounter(page);
	const adminLogSince = createLaravelLogSinceMarker();

	await loginAsSeededAdminByCookie({ baseURL, page, request });
	await page.goto("/en?mode=preview", { waitUntil: "domcontentloaded" });
	await page.reload({ waitUntil: "domcontentloaded" });
	await expect(page.locator("body")).toBeVisible();

	expectEndpointCountsAtMost(
		adminCounts,
		{
			"/api/auth/v1/me": 2,
			"/api/app/v1/account/summary": 2,
			"/api/photon-profiles/v1/workspace": 2,
			"/api/photon/v1/pages/resolve": 2,
			"/api/commerce/catalog/items": 2,
			"/api/commerce/cart/v1/current": 2,
		},
		"admin browser network",
	);

	await expectLaravelLogCountsAtMost(
		adminLogSince,
		{
			"/api/auth/v1/me": 4,
			"/api/app/v1/account/summary": 4,
			"/api/photon-profiles/v1/workspace": 4,
			"/api/photon/v1/pages/resolve": 4,
			"/api/commerce/catalog/items": 4,
			"/api/commerce/cart/v1/current": 4,
		},
		"admin Laravel logs",
	);
});

test("profile branch preview reloads and navigations stay inside Laravel request budgets", async ({
	baseURL,
	page,
	request,
}) => {
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	const profileId = await resolveActiveProfileId(page, request);
	const browserCounts = createRequestCounter(page);
	const logSince = createLaravelLogSinceMarker();

	await page.goto(profilePreviewPath(profileId), {
		waitUntil: "domcontentloaded",
	});
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonProfile"))
		.toBe(profileId);
	await expect
		.poll(() => new URL(page.url()).searchParams.get("photonBranch"))
		.toBe("main");

	await page.reload({ waitUntil: "domcontentloaded" });
	await page.goto(profilePreviewPath(profileId, { nav: String(Date.now()) }), {
		waitUntil: "domcontentloaded",
	});
	await expect(page.locator("body")).toBeVisible();
	await expect
		.poll(() => new URL(page.url()).searchParams.get("mode"))
		.toBe("preview");

	expectEndpointCountsAtMost(
		browserCounts,
		{
			"/api/auth/v1/me": 3,
			"/api/app/v1/account/summary": 3,
			"/api/photon-profiles/v1/workspace": 3,
			"/api/photon/v1/pages/resolve": 3,
			"/api/commerce/catalog/items": 3,
			"/api/commerce/cart/v1/current": 3,
		},
		"profile preview browser network",
	);

	await expectLaravelLogCountsAtMost(
		logSince,
		{
			"/api/auth/v1/me": 4,
			"/api/app/v1/account/summary": 4,
			"/api/photon-profiles/v1/workspace": 4,
			"/api/photon/v1/pages/resolve": 6,
			"/api/commerce/catalog/items": 6,
			"/api/commerce/cart/v1/current": 6,
		},
		"profile preview Laravel logs",
	);
});
