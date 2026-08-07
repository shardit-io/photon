"use client";

import {
	createContext,
	createElement,
	type ReactNode,
	useContext,
	useEffect,
	useMemo,
	useRef,
} from "react";
import { useStoreWithEqualityFn } from "zustand/traditional";
import type { StoreApi } from "zustand/vanilla";
import type {
	NextDataResourceKey,
	NextDataSnapshot,
	NextDataStoreDefinition,
} from "./index";

type AnyStoreDefinition = NextDataStoreDefinition<any, any>;
type EqualityFn<T> = (left: T, right: T) => boolean;

type NextDataFlowContextValue = {
	stores: Map<string, StoreApi<unknown>>;
};

const NextDataFlowContext = createContext<NextDataFlowContextValue | null>(
	null,
);

const readSnapshotValue = <TSnapshot>(
	snapshot: NextDataSnapshot,
	key: NextDataResourceKey<unknown, TSnapshot>,
): TSnapshot | undefined => snapshot[key.id] as TSnapshot | undefined;

export type NextDataFlowProviderProps = {
	children: ReactNode;
	snapshot?: NextDataSnapshot;
	stores: readonly AnyStoreDefinition[];
};

export const NextDataFlowProvider = ({
	children,
	snapshot = {},
	stores,
}: NextDataFlowProviderProps) => {
	const storesRef = useRef<Map<string, StoreApi<unknown>> | null>(null);
	const definitionsRef = useRef<Map<string, AnyStoreDefinition>>(new Map());

	if (!storesRef.current) {
		storesRef.current = new Map(
			stores.map((definition) => {
				definitionsRef.current.set(definition.key.id, definition);

				return [
					definition.key.id,
					definition.createStore(readSnapshotValue(snapshot, definition.key)),
				];
			}),
		);
	}

	useEffect(() => {
		const registry = storesRef.current;

		if (!registry) {
			return;
		}

		for (const definition of stores) {
			definitionsRef.current.set(definition.key.id, definition);

			const existingStore = registry.get(definition.key.id);
			const nextSnapshot = readSnapshotValue(snapshot, definition.key);

			if (!existingStore) {
				registry.set(definition.key.id, definition.createStore(nextSnapshot));
				continue;
			}

			definition.hydrate?.(existingStore, nextSnapshot);
		}
	}, [snapshot, stores]);

	const value = useMemo<NextDataFlowContextValue>(
		() => ({
			stores: storesRef.current ?? new Map(),
		}),
		[],
	);

	return createElement(NextDataFlowContext.Provider, { value }, children);
};

export const useNextDataStoreApi = <TState, TSnapshot = TState>(
	key: NextDataResourceKey<TState, TSnapshot>,
): StoreApi<TState> => {
	const context = useContext(NextDataFlowContext);

	if (!context) {
		throw new Error(
			"useNextDataStoreApi must be used within NextDataFlowProvider",
		);
	}

	const store = context.stores.get(key.id);

	if (!store) {
		throw new Error(`Next data store "${key.id}" is not registered.`);
	}

	return store as StoreApi<TState>;
};

export type NextDataStoreHook<TState> = {
	(): TState;
	<TSelected>(
		selector: (state: TState) => TSelected,
		equalityFn?: EqualityFn<TSelected>,
	): TSelected;
};

export const createNextDataStoreHook = <TState, TSnapshot = TState>(
	key: NextDataResourceKey<TState, TSnapshot>,
): NextDataStoreHook<TState> => {
	const useNextDataStore = <TSelected>(
		selector?: (state: TState) => TSelected,
		equalityFn?: EqualityFn<TSelected>,
	) => {
		const store = useNextDataStoreApi(key);

		return useStoreWithEqualityFn(
			store,
			(selector ?? ((state: TState) => state as unknown as TSelected)) as (
				state: TState,
			) => TSelected,
			equalityFn,
		);
	};

	return useNextDataStore as NextDataStoreHook<TState>;
};
