import { cache } from "react";
import type {
	NextDataResourceKey,
	NextDataSnapshot,
	NextDataSnapshotFromKey,
} from "./index";

export type NextDataServerResource<
	TContext,
	TKey extends NextDataResourceKey<unknown, unknown>,
> = {
	key: TKey;
	shouldLoad?: (context: TContext) => boolean | Promise<boolean>;
	load: (context: TContext) => Promise<NextDataSnapshotFromKey<TKey>>;
	onError?: (
		error: unknown,
		context: TContext,
	) =>
		| NextDataSnapshotFromKey<TKey>
		| undefined
		| Promise<NextDataSnapshotFromKey<TKey> | undefined>;
};

export const defineNextDataServerResource = <
	TContext,
	TKey extends NextDataResourceKey<unknown, unknown>,
>(
	resource: NextDataServerResource<TContext, TKey>,
): NextDataServerResource<TContext, TKey> => resource;

export const createNextDataSnapshot = async <TContext>({
	context,
	resources,
}: {
	context: TContext;
	resources: readonly NextDataServerResource<
		TContext,
		NextDataResourceKey<unknown, unknown>
	>[];
}): Promise<NextDataSnapshot> => {
	const entries = await Promise.all(
		resources.map(async (resource) => {
			if (resource.shouldLoad && !(await resource.shouldLoad(context))) {
				return null;
			}

			try {
				return [resource.key.id, await resource.load(context)] as const;
			} catch (error) {
				if (!resource.onError) {
					throw error;
				}

				const fallback = await resource.onError(error, context);

				return fallback === undefined
					? null
					: ([resource.key.id, fallback] as const);
			}
		}),
	);

	return Object.fromEntries(entries.filter((entry) => entry !== null));
};

export const cacheNextDataLoader = cache;
