import assert from "node:assert/strict";
import test from "node:test";
import * as commerceClientPackage from "@init/commerce/client";
import {
	configureCommercePhotonServer,
	withCommerceResources,
} from "@init/commerce-photon/nextjs";
import { readSource } from "./support/source-paths";

/* package-api-coverage
[
	{
		"importPath": "@init/commerce/client",
		"suite": "fast-contracts",
		"mode": "source-contract",
		"behavior": "commerce client runtime data flow receives the app-owned API transport",
		"assertions": [
			"CommercePhotonDataFlowProvider",
			"syncCommercePhotonCart",
			"createCommercePhotonClientModule",
			"useCommercePhotonClient"
		]
	}
]
*/

test("commerce Photon resources are resolved by the commerce package", () => {
	const serverAppSource = readSource(
		"nextjs/src/application/photon/runtime/server-app.ts",
	);
	const packageSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/nextjs.ts",
	);

	assert.match(packageSource, /export const createCommercePhotonServerModule/);
	assert.match(packageSource, /export const withCommerceResources/);
	assert.match(packageSource, /export const searchCommerceCatalogItems/);
	assert.match(serverAppSource, /createCommercePhotonServerModule/);
	assert.doesNotMatch(serverAppSource, /configureCommercePhotonServer\(api\)/);
	assert.doesNotMatch(serverAppSource, /withCommerceResources/);
	assert.doesNotMatch(serverAppSource, /searchCommerceCatalogItems/);
});

test("commerce client runtime data flow is package-provided and receives app API", () => {
	const clientAppSource = readSource(
		"nextjs/src/application/photon/runtime/client-app.tsx",
	);
	const packageClientSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/client.tsx",
	);

	assert.equal(typeof commerceClientPackage, "object");
	assert.match(packageClientSource, /CommercePhotonDataFlowProvider/);
	assert.match(packageClientSource, /syncCommercePhotonCart/);
	assert.match(packageClientSource, /createCommercePhotonClientModule/);
	assert.match(packageClientSource, /useCommercePhotonClient/);
	assert.match(clientAppSource, /createCommercePhotonClientModule\(\)/);
	assert.doesNotMatch(clientAppSource, /configureCommerceRequest/);
	assert.doesNotMatch(clientAppSource, /CommercePhotonDataFlowProvider/);
});

test("commerce owns cart header rendering and the system header stays package-agnostic", () => {
	const adminHeaderSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-header-shell-definition.tsx",
	);
	const publicHeaderSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-header-shell-public-definition.tsx",
	);
	const headerLinksSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-header-links.ts",
	);
	const commerceSdkSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/sdk.ts",
	);
	const commerceTemplatesSource = readSource(
		"pkg/npm/commerce-foundation/commerce-profile-templates/src/documents.ts",
	);
	const commerceDocumentsSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/documents.ts",
	);
	const commercePhpRootSource = readSource(
		"pkg/php/commerce-foundation/commerce-photon/src/RootServiceProvider.php",
	);
	const commercePhpProductPageSource = readSource(
		"pkg/php/commerce-foundation/commerce-photon/src/Pages/ProductPageDefinition.php",
	);
	const commercePhpCheckoutPageSource = readSource(
		"pkg/php/commerce-foundation/commerce-photon/src/Pages/CheckoutPageDefinition.php",
	);

	for (const source of [
		adminHeaderSource,
		publicHeaderSource,
		headerLinksSource,
	]) {
		assert.doesNotMatch(source, /commerceCartSummary/);
		assert.doesNotMatch(source, /commerce-cart-updated/);
		assert.doesNotMatch(source, /ShoppingCart/);
		assert.doesNotMatch(source, /isCommerceExtensionId/);
		assert.doesNotMatch(source, /hasCommerceBlock/);
		assert.doesNotMatch(source, /getHeaderCartQuantity/);
		assert.doesNotMatch(source, /isCartLinkHref/);
		assert.doesNotMatch(source, /commerceCatalogLink/);
		assert.doesNotMatch(source, /commerce:catalog-link/);
		assert.doesNotMatch(source, /"\/catalog"/);
	}

	assert.match(commerceSdkSource, /component:\s*CommerceHeaderCartAction/);
	assert.match(commerceSdkSource, /prominent:\s*{\s*links:/);
	assert.match(commerceSdkSource, /actions:\s*{\s*actions:/);
	assert.match(commerceSdkSource, /navigation:\s*{\s*navigationColumns:/);
	assert.doesNotMatch(commerceSdkSource, /placement:/);
	assert.match(commerceSdkSource, /useCommerceCartStore/);
	assert.match(
		commerceSdkSource,
		/commerceCheckoutCartHref\s*=\s*"\/checkout\?checkoutStep=cart"/,
	);
	assert.doesNotMatch(commerceTemplatesSource, /createCartDocument/);
	assert.doesNotMatch(commerceTemplatesSource, /href:\s*"\/cart"/);
	assert.doesNotMatch(commerceTemplatesSource, /cart:\s*createPageEntry/);
	assert.doesNotMatch(commerceDocumentsSource, /createCommerceCartDocument/);
	assert.doesNotMatch(commerceDocumentsSource, /"\/cart"/);
	assert.doesNotMatch(commercePhpRootSource, /CartPageDefinition/);
	assert.doesNotMatch(commercePhpProductPageSource, /routeConfig\('cart'/);
	assert.doesNotMatch(commercePhpCheckoutPageSource, /routeConfig\('cart'/);
	assert.doesNotMatch(commercePhpProductPageSource, /['"]\/cart['"]/);
	assert.doesNotMatch(commercePhpCheckoutPageSource, /['"]\/cart['"]/);
	assert.match(commercePhpProductPageSource, /checkoutStep=cart/);
	assert.match(commercePhpCheckoutPageSource, /checkoutStep=cart/);
});

test("commerce package owns commerce blocks instead of the Next.js app", () => {
	const commerceDomainBlocks = new Set([
		"add-to-cart.tsx",
		"cart-summary.tsx",
		"checkout-form.tsx",
		"order-list.tsx",
		"product-grid.tsx",
	]);

	for (const file of [...commerceDomainBlocks, "product-detail.tsx"]) {
		const source = readSource(
			`pkg/npm/commerce-foundation/commerce-photon/src/blocks/${file}`,
		);
		const implementationFile = commerceDomainBlocks.has(file)
			? file.replace(/\.tsx$/, ".container.tsx")
			: file;
		const implementationSource = readSource(
			`pkg/npm/commerce-foundation/commerce-photon/src/blocks/${implementationFile}`,
		);

		if (commerceDomainBlocks.has(file)) {
			assert.match(
				source,
				new RegExp(
					`export \\* from "\\./${file.replace(/\.tsx$/, ".container")}"`,
				),
			);
			assert.match(implementationSource, /useCommercePhotonClient/);
		}
		assert.doesNotMatch(source, /getCommerceRequest/);
		assert.doesNotMatch(source, /@\/src\/application/);
		assert.doesNotMatch(implementationSource, /getCommerceRequest/);
		assert.doesNotMatch(implementationSource, /@\/src\/application/);
	}
});

test("commerce HTTP abstraction remains injectable through axios-like request", () => {
	const commerceSource = readSource(
		"pkg/npm/commerce-foundation/commerce/src/axios-commerce-request.ts",
	);
	const clientSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/client.tsx",
	);

	assert.match(commerceSource, /createAxiosCommerceRequest/);
	assert.match(clientSource, /CommerceAxiosLike/);
	assert.match(clientSource, /services\.http/);
});

test("anonymous SSR cart actor validation resolves to an empty optional cart", async () => {
	configureCommercePhotonServer({
		async request(config) {
			assert.equal(config.url, "/commerce/cart/v1/current");

			return {
				status: 422,
				data: {
					message:
						"Authenticated user or X-Visitor-Session header is required.",
					errors: {
						actor: [
							"Authenticated user or X-Visitor-Session header is required.",
						],
					},
				},
			};
		},
	});

	const resolved = await withCommerceResources("/", {
		document: {
			id: "anonymous-home",
			name: "Anonymous home",
			blocks: [],
		},
		page: {
			route: "/",
		},
		resources: {},
	});

	assert.equal(resolved.resources["commerce.cart"], null);
	assert.equal(resolved.resources.commerceCartSummary, null);
});

test("commerce order list is populated from SSR resources", async () => {
	const calls: Array<{ params?: Record<string, unknown>; url: string }> = [];

	configureCommercePhotonServer({
		async request(config) {
			calls.push({
				params: config.params,
				url: config.url,
			});

			if (config.url === "/commerce/catalog/items") {
				return {
					status: 200,
					data: {
						data: [],
					},
				};
			}

			if (config.url === "/commerce/cart/v1/current") {
				return {
					status: 404,
					data: {
						data: null,
					},
				};
			}

			if (config.url === "/commerce/order/v1/orders") {
				return {
					status: 200,
					data: {
						data: [
							{
								id: "order-1",
								number: "ORD-SSR-1",
								status: "placed",
								currency: "KZT",
								item_count: 1,
								items_quantity: 1,
								subtotal_amount: "1000.00",
								total_amount: "1000.00",
								customer_snapshot: null,
								placed_at: "2026-04-23T00:00:00.000000Z",
								items: [],
							},
						],
					},
				};
			}

			throw new Error(`Unexpected commerce request ${config.url}`);
		},
	});

	const resolved = await withCommerceResources("/account/orders", {
		document: {
			id: "account-orders",
			name: "Account orders",
			route: "/account/orders",
			updatedAt: "2026-04-23T00:00:00.000000Z",
			blocks: [
				{
					id: "orders",
					module: "commerce-photon",
					type: "commerce-order-list",
					props: {
						limit: 7,
					},
				},
			],
		},
		page: {
			route: "/account/orders",
		},
		resources: {},
	});

	assert.deepEqual(resolved.resources.commerceOrders, {
		orders: [
			{
				id: "order-1",
				number: "ORD-SSR-1",
				status: "placed",
				currency: "KZT",
				item_count: 1,
				items_quantity: 1,
				subtotal_amount: "1000.00",
				total_amount: "1000.00",
				customer_snapshot: null,
				placed_at: "2026-04-23T00:00:00.000000Z",
				items: [],
			},
		],
		status: "ready",
		limit: 7,
	});
	assert.deepEqual(
		calls.find((call) => call.url === "/commerce/order/v1/orders")?.params,
		{ limit: 7 },
	);

	const orderListSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/blocks/order-list.container.tsx",
	);
	const publicProjectionSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/server/public-page-projection.ts",
	);

	assert.match(orderListSource, /resources\.commerceOrders/);
	assert.doesNotMatch(orderListSource, /useState<CommerceOrder\[]>\(\[]\)/);
	assert.match(publicProjectionSource, /"commerceOrders"/);
});

test("commerce add-to-cart keeps product binding stable while debounced writes are pending", () => {
	const addToCartSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/blocks/add-to-cart.container.tsx",
	);

	assert.match(addToCartSource, /const rawProduct = usePhotonValueAtPath/);
	assert.match(addToCartSource, /normalizeCommerceProduct\(rawProduct\)/);
	assert.match(addToCartSource, /\[rawProduct\]/);
	assert.match(addToCartSource, /queueQuantity\(1, \{ immediate: true \}\)/);
	assert.doesNotMatch(
		addToCartSource,
		/normalizeCommerceProduct\(\s*usePhotonValueAtPath/,
	);
});
