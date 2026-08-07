import type { CommerceRequest } from "./types";

let configuredCommerceRequest: CommerceRequest | null = null;

export const configureCommerceRequest = (
	request: CommerceRequest | null | undefined,
) => {
	configuredCommerceRequest = request ?? null;
};

export const resetCommerceRequest = () => {
	configuredCommerceRequest = null;
};

export const getCommerceRequest = (): CommerceRequest => {
	if (configuredCommerceRequest) {
		return configuredCommerceRequest;
	}

	throw new Error(
		"Commerce request is not configured. Pass an axios-backed request with configureCommerceRequest(createAxiosCommerceRequest(api)).",
	);
};
