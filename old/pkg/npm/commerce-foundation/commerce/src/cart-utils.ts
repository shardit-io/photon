import type { CommerceCart } from "./types";

export const toCommerceAmountNumber = (
	amount: null | number | string | undefined,
) => {
	const value = Number(amount ?? 0);

	return Number.isFinite(value) ? value : 0;
};

export const normalizeCommerceCartTotals = (
	cart: CommerceCart | null | undefined,
): CommerceCart | null => {
	if (!cart) {
		return null;
	}

	const subtotal = cart.items.reduce(
		(total, item) => total + toCommerceAmountNumber(item.line_base_total),
		0,
	);
	const total = cart.items.reduce(
		(sum, item) => sum + toCommerceAmountNumber(item.line_total),
		0,
	);
	const itemsQuantity = cart.items.reduce(
		(sum, item) => sum + Number(item.quantity ?? 0),
		0,
	);

	return {
		...cart,
		item_count: cart.items.length,
		items_quantity: itemsQuantity,
		subtotal_amount: subtotal,
		total_amount: total,
	};
};

export const applyCommerceCartItemQuantity = (
	cart: CommerceCart,
	itemId: string,
	quantity: number,
): CommerceCart => {
	const nextItems = cart.items.flatMap((item) => {
		if (item.id !== itemId) {
			return [item];
		}

		if (quantity <= 0) {
			return [];
		}

		return [
			{
				...item,
				quantity,
				line_base_total: toCommerceAmountNumber(item.base_price) * quantity,
				line_total: toCommerceAmountNumber(item.unit_price) * quantity,
			},
		];
	});

	return normalizeCommerceCartTotals({
		...cart,
		items: nextItems,
	})!;
};
