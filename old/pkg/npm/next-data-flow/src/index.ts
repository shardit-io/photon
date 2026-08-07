import type { StoreApi } from "zustand/vanilla";

export type NextDataResourceKey<TState, TSnapshot = TState> = {
	readonly id: string;
	readonly __state?: TState;
	readonly __snapshot?: TSnapshot;
};

export type NextDataSnapshot = Record<string, unknown>;

export type NextDataStoreDefinition<TState, TSnapshot = TState> = {
	key: NextDataResourceKey<TState, TSnapshot>;
	createStore: (snapshot: TSnapshot | undefined) => StoreApi<TState>;
	hydrate?: (store: StoreApi<TState>, snapshot: TSnapshot | undefined) => void;
};

export type NextDataStoreFromDefinition<TDefinition> =
	TDefinition extends NextDataStoreDefinition<infer TState, unknown>
		? TState
		: never;

export type NextDataSnapshotFromKey<TKey> =
	TKey extends NextDataResourceKey<unknown, infer TSnapshot>
		? TSnapshot
		: never;

export const createNextDataResourceKey = <TState, TSnapshot = TState>(
	id: string,
): NextDataResourceKey<TState, TSnapshot> => ({ id });

export const defineNextDataStore = <TState, TSnapshot = TState>(
	definition: NextDataStoreDefinition<TState, TSnapshot>,
): NextDataStoreDefinition<TState, TSnapshot> => definition;
