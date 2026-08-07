import { getCommerceRequest } from "./commerce-request-config";
import type {
	CommerceCart,
	CommerceCatalogItem,
	CommerceOrder,
	CommerceRequest,
} from "./types";

export type ListCommerceCatalogItemsInput = {
	search?: null | string;
};

export type AddCommerceCartItemInput = {
	catalogItemId: string;
	catalogItemType?: null | string;
	quantity?: number;
	replace?: boolean;
};

export type UpdateCommerceCartItemInput = {
	quantity: number;
};

export type CheckoutCommerceCartInput = {
	cartId?: null | string;
	customerSnapshot?: Record<string, unknown>;
};

export const createCommerceClient = (
	request: CommerceRequest = getCommerceRequest(),
) => ({
	listCatalogItems: (input: ListCommerceCatalogItemsInput = {}) =>
		request<{ data: CommerceCatalogItem[] }>({
			path: "/commerce/catalog/items",
			params: {
				search: input.search ?? undefined,
			},
		}),
	getCatalogItem: (slug: string) =>
		request<{ data: CommerceCatalogItem }>({
			path: `/commerce/catalog/items/${encodeURIComponent(slug)}`,
		}),
	getCurrentCart: () =>
		request<{ data: CommerceCart }>({
			path: "/commerce/cart/v1/current",
		}),
	syncCurrentCart: () =>
		request<{ data: CommerceCart }>({
			path: "/commerce/cart/v1/current/sync",
			method: "POST",
		}),
	addCartItem: (input: AddCommerceCartItemInput) =>
		request<{ data: CommerceCart }>({
			path: "/commerce/cart/v1/current/items",
			method: "POST",
			body: {
				catalog_item_id: input.catalogItemId,
				catalog_item_type: input.catalogItemType ?? undefined,
				quantity: input.quantity ?? 1,
				replace: input.replace ?? false,
			},
		}),
	updateCartItem: (itemId: string, input: UpdateCommerceCartItemInput) =>
		request<{ data: CommerceCart }>({
			path: `/commerce/cart/v1/current/items/${encodeURIComponent(itemId)}`,
			method: "PATCH",
			body: {
				quantity: input.quantity,
			},
		}),
	removeCartItem: (itemId: string) =>
		request<{ data: CommerceCart }>({
			path: `/commerce/cart/v1/current/items/${encodeURIComponent(itemId)}`,
			method: "DELETE",
		}),
	checkout: (input: CheckoutCommerceCartInput = {}) =>
		request<{ data: CommerceOrder }>({
			path: "/commerce/order/v1/checkout",
			method: "POST",
			body: {
				cart_id: input.cartId ?? undefined,
				customer_snapshot: input.customerSnapshot ?? undefined,
			},
		}),
	listOrders: (input: { limit?: number } = {}) =>
		request<{ data: CommerceOrder[] }>({
			path: "/commerce/order/v1/orders",
			params: {
				limit: input.limit,
			},
		}),
});
