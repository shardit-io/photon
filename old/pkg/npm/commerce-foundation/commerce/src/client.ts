"use client";

import {
	createNextDataResourceKey,
	defineNextDataStore,
} from "@init/next-data-flow";
import { createNextDataStoreHook } from "@init/next-data-flow/client";
import { createStore } from "zustand/vanilla";
import {
	applyCommerceCartItemQuantity,
	normalizeCommerceCartTotals,
} from "./cart-utils";
import { commerceCartResourceId } from "./resources";
import type { CommerceCart } from "./types";

export type CommerceCartStoreState = {
	cart: CommerceCart | null;
	status: "idle" | "loading" | "ready" | "saving" | "error";
	setCart: (cart: CommerceCart | null) => void;
	setStatus: (status: CommerceCartStoreState["status"]) => void;
	applyItemQuantity: (itemId: string, quantity: number) => CommerceCart | null;
};

export const commerceCartResourceKey = createNextDataResourceKey<
	CommerceCartStoreState,
	CommerceCart | null
>(commerceCartResourceId);

const createCommerceCartStoreState = (
	initialCart: CommerceCart | null | undefined,
): CommerceCartStoreState => ({
	cart: normalizeCommerceCartTotals(initialCart),
	status: initialCart ? "ready" : "idle",
	setCart: () => undefined,
	setStatus: () => undefined,
	applyItemQuantity: () => null,
});

export const commerceCartStoreDefinition = defineNextDataStore<
	CommerceCartStoreState,
	CommerceCart | null
>({
	key: commerceCartResourceKey,
	createStore: (initialCart) =>
		createStore<CommerceCartStoreState>()((set, get) => ({
			...createCommerceCartStoreState(initialCart),
			setCart: (cart) =>
				set({
					cart: normalizeCommerceCartTotals(cart),
					status: cart ? "ready" : "idle",
				}),
			setStatus: (status) => set({ status }),
			applyItemQuantity: (itemId, quantity) => {
				const currentCart = get().cart;

				if (!currentCart) {
					return null;
				}

				const nextCart = applyCommerceCartItemQuantity(
					currentCart,
					itemId,
					quantity,
				);

				set({
					cart: nextCart,
					status: "ready",
				});

				return nextCart;
			},
		})),
	hydrate: (store, initialCart) => {
		store.setState({
			cart: normalizeCommerceCartTotals(initialCart),
			status: initialCart ? "ready" : "idle",
		});
	},
});

export const useCommerceCartStore = createNextDataStoreHook(
	commerceCartResourceKey,
);
