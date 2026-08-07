export type CommerceCatalogItem = {
	id: string;
	type: string;
	status: string;
	sku: null | string;
	name: string;
	slug: string;
	description: null | string;
	public_price_amount: number;
	currency: string;
	inventory_mode: string;
	service_duration_minutes: null | number;
	tracked: boolean;
	cover_image?: null | string;
};

export type CommerceCatalogItemView = {
	id: string;
	type?: null | string;
	status?: null | string;
	sku?: null | string;
	name: string;
	slug: string;
	description?: null | string;
	publicPriceAmount: number;
	currency: string;
	inventoryMode?: null | string;
	serviceDurationMinutes?: null | number;
	tracked?: boolean;
	href?: null | string;
	catalogHref?: null | string;
	coverImage?: null | string;
};

export type CommerceCartItem = {
	id: string;
	catalog_item_type: null | string;
	catalog_item_id: string;
	name: null | string;
	sku: null | string;
	type: null | string;
	quantity: number;
	base_price: number | string;
	unit_price: number | string;
	line_base_total: number | string;
	line_total: number | string;
	pricing_snapshot: Record<string, unknown> | null;
	catalog_snapshot: Record<string, unknown> | null;
	meta?: Record<string, unknown> | null;
	cover_image?: null | string;
	coverImage?: null | string;
};

export type CommerceCart = {
	id: string;
	status: null | string;
	actor: {
		type: null | string;
		id: null | string;
		authenticated: boolean;
	};
	currency: string;
	item_count: number;
	items_quantity: number;
	subtotal_amount: number | string;
	total_amount: number | string;
	checked_out_at: null | string;
	updated_at: null | string;
	items: CommerceCartItem[];
};

export type CommerceOrder = {
	id: string;
	number: string;
	status: null | string;
	currency: string;
	item_count: number;
	items_quantity: number;
	subtotal_amount: number | string;
	total_amount: number | string;
	customer_snapshot: Record<string, unknown> | null;
	placed_at: null | string;
	items: CommerceCartItem[];
};

export type CommerceRequestInput = {
	path: string;
	method?: "DELETE" | "GET" | "PATCH" | "POST";
	params?: Record<string, unknown>;
	body?: unknown;
	headers?: Record<string, string>;
};

export type CommerceRequest = <T>(input: CommerceRequestInput) => Promise<T>;
