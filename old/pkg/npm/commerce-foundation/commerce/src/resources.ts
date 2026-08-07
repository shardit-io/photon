import { createNextDataResourceKey } from "@init/next-data-flow";
import type { CommerceCart } from "./types";

export const commerceCartResourceId = "commerce.cart";

export const commerceCartSnapshotKey =
	createNextDataResourceKey<CommerceCart | null>(commerceCartResourceId);
