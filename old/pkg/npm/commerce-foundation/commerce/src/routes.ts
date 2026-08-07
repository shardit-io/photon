const trimSlashes = (value: string) => value.trim().replace(/^\/+|\/+$/g, "");

export const buildCommerceCatalogRoute = () => "/catalog";

export const buildCommerceProductRoute = (slug: string) =>
	`/catalog/${trimSlashes(slug)}`;

export const buildCommerceCartRoute = () => "/cart";

export const buildCommerceCheckoutRoute = () => "/checkout";

export const buildCommerceAccountOrdersRoute = () => "/account/orders";
